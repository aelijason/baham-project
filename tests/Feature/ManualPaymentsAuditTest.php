<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Regressions for defects found in the 2026-12-26 Payments & Transactions browser audit. */
class ManualPaymentsAuditTest extends TestCase
{
    use RefreshDatabase;

    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp', 'payments.admin_alert_email' => null]);
        $this->storageRoot = sys_get_temp_dir().'/baham-payment-audit-'.Str::uuid();
        mkdir($this->storageRoot);
        config(['filesystems.disks.local.root' => $this->storageRoot]);
        Storage::forgetDisk('local');
        Queue::fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storageRoot);
        parent::tearDown();
    }

    private function user(Role $role = Role::Member): User
    {
        return User::factory()->create(['role' => $role, 'email' => Str::uuid().'@example.test']);
    }

    private function image(): UploadedFile
    {
        $image = imagecreatetruecolor(40, 40);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 210, 190));
        ob_start();
        imagepng($image);
        $bytes = ob_get_clean();
        imagedestroy($image);

        return UploadedFile::fake()->createWithContent('receipt.png', $bytes);
    }

    /** @return array{0: User, 1: User, 2: object, 3: int} admin, member, order, account id */
    private function pendingOrder(): array
    {
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $this->actingAs($admin)->post(route('admin.payment-accounts.store'), ['account_id' => 'new', 'method' => 'jazzcash', 'account_title' => 'Baham Marriage Bureau', 'account_number' => '03001234567'])->assertRedirect();
        $accountId = (int) DB::table('payment_accounts')->max('id');
        $this->actingAs($member)->post(route('member.payments.store'), ['selection' => 'standard:1', 'terms' => '1'])->assertRedirect();

        return [$admin, $member, DB::table('payment_orders')->where('user_id', $member->id)->first(), $accountId];
    }

    public function test_admin_page_views_do_not_use_up_the_approval_rate_limit(): void
    {
        RateLimiter::clear('');
        [$admin, $member, $order, $accountId] = $this->pendingOrder();
        $this->actingAs($member)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => 'TX-RATE-1', 'proof' => $this->image()])->assertRedirect();
        $submission = DB::table('payment_submissions')->where('payment_order_id', $order->id)->value('id');

        // An admin reviewing payments loads lists, review pages and proof images well past the approve limit of 20.
        for ($i = 0; $i < 25; $i++) {
            $this->actingAs($admin)->get(route($i % 2 ? 'admin.payments.index' : 'admin.payments.show', $i % 2 ? [] : [$submission]))->assertOk();
        }

        $this->actingAs($admin)->post(route('admin.payments.approve', $submission), ['funds_confirmed' => '1'])
            ->assertRedirect(route('admin.payments.show', $submission))->assertSessionHas('toast');
        $this->assertSame('successful', DB::table('payment_orders')->where('id', $order->id)->value('status'));
    }

    public function test_every_payment_route_throttle_has_its_own_prefix(): void
    {
        foreach (app('router')->getRoutes() as $route) {
            if (! str_starts_with($route->getName() ?? '', 'admin.payment') && ! str_starts_with($route->getName() ?? '', 'member.payments.')) {
                continue;
            }
            foreach ($route->gatherMiddleware() as $middleware) {
                if (is_string($middleware) && str_starts_with($middleware, 'throttle:')) {
                    $this->assertCount(3, explode(',', substr($middleware, 9)), $route->getName().' uses an unprefixed throttle that shares the per-user counter');
                }
            }
        }
    }

    public function test_form_errors_return_to_the_form_even_after_a_proof_file_was_opened(): void
    {
        [$admin, $member, $order, $accountId] = $this->pendingOrder();
        $orderUrl = route('member.payments.order', $order->reference);
        $this->actingAs($member)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => 'TX-BACK-1', 'proof' => $this->image()])->assertRedirect($orderUrl);
        $submission = (int) DB::table('payment_submissions')->where('payment_order_id', $order->id)->value('id');
        $show = route('admin.payments.show', $submission);
        $proof = route('admin.payments.proof', $submission);

        // The review page's <img> loads the proof after the page itself, so the proof is the last GET in the session.
        $this->actingAs($admin)->get($show)->assertOk();
        $this->get($proof)->assertOk();
        $this->from($proof)->post(route('admin.payments.approve', $submission))->assertRedirect($show)->assertSessionHasErrors('funds_confirmed');
        $page = $this->followingRedirects()->from($proof)->post(route('admin.payments.approve', $submission))->assertOk()->assertSee(__('admin_payments.confirm_required'))->getContent();
        $this->assertMatchesRegularExpression('/<details class="payments-decision-step"\s+open\s*>\s*<summary[^>]*emerald/', $page);
        $this->from($proof)->post(route('admin.payments.reject', $submission), ['reason' => 'bad'])->assertRedirect($show)->assertSessionHasErrors('reason');
        // The decision that failed is reopened with what the admin typed, so the error is next to its field.
        $page = $this->followingRedirects()->from($proof)->post(route('admin.payments.reject', $submission), ['reason' => 'bad'])->assertOk()->assertSee('>bad</textarea>', false)->getContent();
        $this->assertMatchesRegularExpression('/<details class="payments-decision-step"\s+open\s*>\s*<summary[^>]*burgundy/', $page);
        $this->assertDoesNotMatchRegularExpression('/<details class="payments-decision-step"\s+open\s*>\s*<summary[^>]*emerald/', $page);
        $this->from($proof)->post(route('admin.payment-accounts.store'), ['account_id' => 'new', 'method' => 'bank_transfer'])->assertRedirect(route('admin.payment-accounts.index'))->assertSessionHasErrors('bank_name');
        $this->from($proof)->post(route('admin.payments.alerts.read'))->assertRedirect(route('admin.payments.index'));
        $filtered = route('admin.payments.index', ['status' => 'all']);
        $this->from($filtered)->post(route('admin.payments.alerts.read'))->assertRedirect($filtered);

        // A member who opened their proof or a receipt in another tab gets errors on the form they used.
        $memberProof = route('member.payments.proof', [$order->reference, $submission]);
        $this->actingAs($member)->from($memberProof)->post(route('member.payments.store'), ['selection' => 'standard:1'])->assertRedirect(route('member.payments.checkout'))->assertSessionHasErrors('terms');
        $this->from($memberProof)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId])->assertRedirect($orderUrl)->assertSessionHasErrors('transaction_id');
        $this->from($memberProof)->post(route('member.payments.cancel', $order->reference))->assertRedirect($orderUrl)->assertSessionHasErrors('order');
        $this->from($memberProof)->get(route('member.payments.checkout', ['plan' => 'gold']))->assertRedirect(route('member.payments.checkout'));

        // Another member posting an incomplete form to this order learns nothing and is not sent to it.
        $this->actingAs($this->user())->post(route('member.payments.submit', $order->reference), [])->assertNotFound();
    }

    public function test_payment_index_names_fit_the_mysql_identifier_limit(): void
    {
        $indexes = DB::table('sqlite_master')->where('type', 'index')->whereNotNull('sql')
            ->where(fn ($q) => $q->where('tbl_name', 'like', 'payment_%')->orWhereIn('tbl_name', ['member_subscriptions', 'admin_notifications']))
            ->pluck('name');

        $this->assertContains('payment_txn_claims_method_txn_unique', $indexes);
        foreach ($indexes as $name) {
            $this->assertLessThanOrEqual(64, strlen($name), $name.' exceeds MySQL\'s 64-character identifier limit');
        }
    }

    public function test_an_oversized_or_failed_proof_upload_names_the_five_megabyte_limit(): void
    {
        [, $member, $order, $accountId] = $this->pendingOrder();
        $message = __('member_payments.proof_invalid');

        // Over upload_max_filesize: PHP reports a failed upload.
        $tmp = tempnam(sys_get_temp_dir(), 'proof');
        file_put_contents($tmp, 'x');
        $failed = new UploadedFile($tmp, 'large.png', 'image/png', UPLOAD_ERR_INI_SIZE, true);
        $this->actingAs($member)->from(route('member.payments.order', $order->reference))
            ->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => 'TX-BIG-1', 'proof' => $failed])
            ->assertSessionHasErrors(['proof' => $message]);
        // Under PHP's limit but over the 5 MB rule.
        $this->actingAs($member)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => 'TX-BIG-2', 'proof' => UploadedFile::fake()->create('large.png', 6000, 'image/png')])
            ->assertSessionHasErrors(['proof' => $message]);
        @unlink($tmp);
        $this->assertSame(0, DB::table('payment_submissions')->count());

        // The page gives the browser the limit so it can refuse the file before uploading.
        $this->actingAs($member)->get(route('member.payments.order', $order->reference))
            ->assertSee('data-max-bytes="5242880"', false)->assertSee('data-too-large="'.e($message).'"', false);
    }

    public function test_validation_messages_use_readable_field_names(): void
    {
        [$admin, $member, $order, $accountId] = $this->pendingOrder();
        $this->actingAs($member)->post(route('member.payments.store'), ['selection' => 'basic:1'])
            ->assertSessionHasErrors(['terms' => __('member_payments.terms_required')]);
        $this->actingAs($member)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => '=cmd', 'proof' => $this->image()])
            ->assertSessionHasErrors(['transaction_id' => __('validation.regex', ['attribute' => __('member_payments.transaction_id')])]);
        $this->actingAs($admin)->post(route('admin.payment-accounts.store'), ['account_id' => 'new', 'method' => 'bank_transfer', 'account_title' => 'Baham', 'account_number' => '123456'])
            ->assertSessionHasErrors(['bank_name' => __('admin_payments.bank_name_required')]);
    }

    public function test_invalid_admin_filters_are_ignored_instead_of_redirecting(): void
    {
        $admin = $this->user(Role::Admin);
        $this->actingAs($admin)->get(route('admin.payments.index', ['status' => 'bogus', 'method' => 'paypal', 'from' => '2026-12-27', 'to' => '2026-12-26']))
            ->assertOk()->assertSessionHasNoErrors()
            ->assertSee('value="2026-12-26"', false)->assertSee('value="2026-12-27"', false);
        $this->actingAs($admin)->get(route('admin.payments.index', ['to' => 'not-a-date']))->assertOk();
    }

    public function test_admin_entered_text_is_direction_isolated_and_copy_results_are_announced(): void
    {
        [$admin, $member, $order] = $this->pendingOrder();
        DB::table('payment_accounts')->update(['instructions' => 'Write your order reference in the note.']);
        $this->actingAs($member)->get(route('member.payments.order', $order->reference))->assertOk()
            ->assertSee('<bdi>Baham Marriage Bureau</bdi>', false)
            ->assertSee('<small class="payments-instructions" dir="auto">', false)
            ->assertSee('<p class="payments-live" role="status" aria-live="polite" data-copy-status></p>', false);
        $this->actingAs($admin)->get(route('admin.payment-accounts.index'))->assertSee('<bdi>Baham Marriage Bureau</bdi>', false);
    }

    public function test_the_admin_attempt_history_uses_the_payment_card_table(): void
    {
        [$admin, $member, $order, $accountId] = $this->pendingOrder();
        $this->actingAs($member)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => 'TX-HIST-1', 'proof' => $this->image()])->assertRedirect();
        $submission = (int) DB::table('payment_submissions')->where('payment_order_id', $order->id)->value('id');
        $this->actingAs($admin)->post(route('admin.payments.reject', $submission), ['reason' => 'Amount does not match the statement.'])->assertRedirect();

        // Six columns scrolled sideways below 1200px; as cards every value keeps its label.
        $page = $this->get(route('admin.payments.show', $submission))->assertOk()->getContent();
        $this->assertStringContainsString('aria-label="'.__('admin_payments.history').'"><table class="admin-table payments-table">', $page);
        foreach (['attempt', 'submitted', 'method', 'transaction_id', 'status', 'reviewed_by'] as $label) {
            $this->assertStringContainsString('<td data-label="'.e(__('admin_payments.'.$label)).'">', $page);
        }
        $this->assertStringContainsString('<small dir="auto">Amount does not match the statement.</small>', $page);
    }

    public function test_urdu_payment_dates_are_localised_and_kept_apart_from_left_to_right_ids(): void
    {
        [$admin, $member, $order, $accountId] = $this->pendingOrder();
        $this->actingAs($member)->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => 'TX-URDU-1', 'proof' => $this->image()])->assertRedirect();
        $submission = (int) DB::table('payment_submissions')->where('payment_order_id', $order->id)->value('id');
        DB::table('payment_submissions')->where('id', $submission)->update(['submitted_at' => '2026-12-26 05:00:00']);
        $urdu = '26 دسمبر 2026, 10:00 صبح';

        // An English date inside Urdu text was reordered by the browser ("Dec 2026, 10:00 AM 26").
        $this->actingAs($member)->post('/language', ['locale' => 'ur', 'return_route' => 'home']);
        $this->get(route('member.payments.order', $order->reference))->assertOk()
            ->assertSee('<bdi dir="ltr">TX-URDU-1</bdi> · <bdi>'.$urdu.'</bdi>', false);
        $this->actingAs($admin)->post('/language', ['locale' => 'ur', 'return_route' => 'home']);
        $this->get(route('admin.payments.show', $submission))->assertOk()->assertSee('#1 · <bdi>'.$urdu.'</bdi>', false);
        $this->get(route('admin.payments.index'))->assertOk()->assertSee($urdu)->assertDontSee('26 Dec 2026');

        // Account numbers such as 0300-1234567 wrapped at the hyphen on phones ("0300-" / "1234567").
        $code = '<span class="payments-code" dir="ltr">03001234567</span>';
        $this->get(route('admin.payments.show', $submission))->assertSee($code, false);
        $this->get(route('admin.payment-accounts.index'))->assertSee($code, false);
        $this->assertStringContainsString('.payments-code { white-space: nowrap; }', File::get(resource_path('css/app.css')));
    }

    public function test_the_overview_offers_the_plans_instead_of_recent_transactions(): void
    {
        $member = $this->user();
        $page = $this->actingAs($member)->get(route('member.payments'))->assertOk()
            ->assertSee(__('member_payments.plans_heading'))
            ->assertDontSee(__('member_payments.recent'))
            ->assertSee('PKR 1,500')->assertSee('PKR 3,000')->assertSee('PKR 4,000')->getContent();
        foreach (['basic', 'standard', 'premium'] as $plan) {
            $this->assertStringContainsString('href="'.e(route('member.payments.checkout', ['plan' => $plan])).'"', $page);
        }
        // The plans come before the quick actions, straight after the summary cards.
        $this->assertLessThan(strpos($page, 'payments-quick-heading'), strpos($page, 'payments-plans-heading'));

        // A chosen plan preselects its first duration on checkout; accepting it opens the order with the payment accounts.
        [, $buyer, $order] = $this->pendingOrder();
        $this->actingAs($buyer)->get(route('member.payments.checkout', ['plan' => 'premium']))->assertOk()->assertSee('value="premium:1" required checked', false);
        $this->get(route('member.payments.order', $order->reference))->assertOk()->assertSee('Baham Marriage Bureau')->assertSee('name="transaction_id"', false)->assertSee('name="proof"', false);
        $this->get(route('member.payments'))->assertSee(__('member_payments.open_order_notice', ['reference' => $order->reference]));
    }

    public function test_members_can_send_payment_details_when_no_baham_account_is_listed(): void
    {
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $this->actingAs($member)->post(route('member.payments.store'), ['selection' => 'basic:1', 'terms' => '1'])->assertRedirect();
        $order = DB::table('payment_orders')->where('user_id', $member->id)->first();
        $orderUrl = route('member.payments.order', $order->reference);

        // The form is shown without any listed account; the member names the method instead.
        $this->get($orderUrl)->assertOk()->assertSee(__('member_payments.no_accounts'))->assertSee('<select id="method" name="method" required', false)
            ->assertSee(__('member_payments.how_to_pay'))->assertSee(__('member_payments.pay_without_listed_accounts'))->assertDontSee(__('member_payments.accounts_title'));
        $this->post(route('member.payments.submit', $order->reference), ['method' => 'card', 'transaction_id' => 'TX-NOACC-1', 'proof' => $this->image()])
            ->assertRedirect($orderUrl)->assertSessionHasErrors('method');
        $this->post(route('member.payments.submit', $order->reference), ['transaction_id' => 'TX-NOACC-1', 'proof' => $this->image()])
            ->assertRedirect($orderUrl)->assertSessionHasErrors('method');
        $this->post(route('member.payments.submit', $order->reference), ['method' => 'easypaisa', 'transaction_id' => 'TX-NOACC-1', 'sender' => '0345 1112223', 'proof' => $this->image()])
            ->assertRedirect($orderUrl)->assertSessionHasNoErrors();

        $submission = DB::table('payment_submissions')->where('payment_order_id', $order->id)->first();
        $this->assertSame('easypaisa', $submission->method);
        $this->assertNull($submission->payment_account_id);
        $this->assertSame(['method' => 'easypaisa'], json_decode($submission->account_snapshot, true));
        $this->assertSame('under_review', DB::table('payment_orders')->where('id', $order->id)->value('status'));
        $this->assertSame(0, DB::table('member_subscriptions')->where('user_id', $member->id)->count(), 'Nothing is activated before the admin accepts.');
        $this->assertSame(1, DB::table('payment_mail_outbox')->where('template', 'admin_proof_submitted')->count(), 'The business is emailed.');

        // The admin sees the reported method and the details, and accepting activates the plan.
        $this->actingAs($admin)->get(route('admin.payments.show', $submission->id))->assertOk()
            ->assertSee(__('admin_payments.no_account_chosen'))->assertSee('Easypaisa')->assertSee('TX-NOACC-1')->assertSee('0345 1112223');
        $this->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1'])->assertRedirect();
        $this->assertSame('basic', DB::table('member_subscriptions')->where('user_id', $member->id)->value('plan_code'));
        $this->actingAs($member)->get(route('member.payments.receipt', $order->reference))->assertOk();

        // Once Baham lists an account, the member must choose it; a bare method is refused.
        [, $second, $secondOrder] = $this->pendingOrder();
        $this->actingAs($second)->post(route('member.payments.submit', $secondOrder->reference), ['method' => 'jazzcash', 'transaction_id' => 'TX-NOACC-2', 'proof' => $this->image()])
            ->assertSessionHasErrors('payment_account_id');
        $this->assertSame(0, DB::table('payment_submissions')->where('payment_order_id', $secondOrder->id)->count());
    }

    public function test_payment_tables_keep_button_colours_and_become_cards_before_columns_overflow(): void
    {
        $css = File::get(resource_path('css/app.css'));
        // Shared table links must not recolour <x-button> links (white text became green on green).
        $this->assertStringContainsString('.admin-table a:not(.baham-button) {', $css);
        $this->assertDoesNotMatchRegularExpression('/^\.admin-table a \{/m', $css);
        // Card mode must cancel the shared 590px table minimum, or values sit outside the visible card.
        $this->assertMatchesRegularExpression('/@media \(max-width: 1199px\) \{\s*\.payments-table \{ min-width: 0; \}/', $css);
        // Hidden header text must not escape the scroll area and widen the page.
        $this->assertStringContainsString('.payments-table-wrap, .admin-table-wrap:has(> .payments-table) { position: relative; }', $css);
    }

    public function test_listed_accounts_appear_once_inside_the_proof_form_with_button_controls(): void
    {
        [, $member, $order] = $this->pendingOrder();
        DB::table('payment_accounts')->update(['method' => 'bank_transfer', 'bank_name' => 'Example Bank', 'iban' => 'PK00EXAM0000000000000001', 'instructions' => 'Note the reference.']);
        $page = $this->actingAs($member)->get(route('member.payments.order', $order->reference))->assertOk()
            // The separate "Pay to one of these accounts" card was removed at the owner's request; the choices carry every detail.
            ->assertDontSee(__('member_payments.accounts_title'))->assertDontSee('aria-labelledby="pay-accounts"', false)
            ->assertSee('<fieldset aria-describedby="paid_to_help">', false)
            ->assertSee(__('member_payments.accounts_help', ['reference' => $order->reference]))
            ->assertSee('<bdi>Example Bank</bdi>', false)
            ->assertSee('<span class="payments-code" dir="ltr">PK00EXAM0000000000000001</span>', false)
            ->assertSee('<small class="payments-instructions" dir="auto">Note the reference.</small>', false);
        $this->assertSame(1, substr_count($page->getContent(), '03001234567'), 'Each account number is shown once.');

        $css = File::get(resource_path('css/app.css'));
        $this->assertStringContainsString('.payments-form > .baham-button { justify-self: start; }', $css);
        $this->assertStringContainsString('.payments-field input[type="file"]::file-selector-button {', $css);
        // The picker and the fieldset must not widen the form past its card on a 360px phone.
        $this->assertStringContainsString('.payments-form > :is(fieldset, .payments-field) { min-width: 0; }', $css);
    }
}

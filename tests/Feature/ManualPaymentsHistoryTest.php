<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\PaymentEmail;
use App\Modules\Billing\ReceiptPdf;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Phase 2: payment history, filters, CSV export, details timeline and receipts. */
class ManualPaymentsHistoryTest extends TestCase
{
    use RefreshDatabase;

    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp', 'payments.admin_alert_email' => null]);
        $this->storageRoot = sys_get_temp_dir().'/baham-payment-history-tests-'.Str::uuid();
        mkdir($this->storageRoot);
        config(['filesystems.disks.local.root' => $this->storageRoot]);
        Storage::forgetDisk('local');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->storageRoot);
        parent::tearDown();
    }

    private function user(Role $role = Role::Member, array $attributes = []): User
    {
        return User::factory()->create(array_merge(['role' => $role, 'email' => Str::uuid().'@example.test'], $attributes));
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

    /** Runs the real member and admin flow up to approval and returns the approved order. */
    private function approvedOrder(User $member, User $admin, string $transactionId = 'TX-5001'): object
    {
        $this->actingAs($admin)->post(route('admin.payment-accounts.store'), ['account_id' => 'new', 'method' => 'easypaisa', 'account_title' => 'Baham Accounts', 'account_number' => '03111234567']);
        $accountId = (int) DB::table('payment_accounts')->max('id');
        $this->actingAs($member)->post(route('member.payments.store'), ['selection' => 'basic:1', 'terms' => '1']);
        $order = DB::table('payment_orders')->where('user_id', $member->id)->latest('id')->first();
        $this->post(route('member.payments.submit', $order->reference), ['payment_account_id' => $accountId, 'transaction_id' => $transactionId, 'proof' => $this->image()])->assertSessionHasNoErrors();
        $submission = DB::table('payment_submissions')->where('payment_order_id', $order->id)->first();
        $this->actingAs($admin)->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1'])->assertSessionHasNoErrors();

        return DB::table('payment_orders')->find($order->id);
    }

    /** Isolated synthetic history row for list and export tests (bypasses the one-open-order rule). */
    private function fixtureOrder(User $member, string $status, int $totalMinor, string $createdAt, ?string $transactionId = null, string $method = 'jazzcash'): object
    {
        $reference = 'BHM-ORD-20261201-'.Str::upper(Str::random(6));
        $id = DB::table('payment_orders')->insertGetId([
            'reference' => $reference, 'user_id' => $member->id, 'service' => 'membership', 'plan_code' => 'standard', 'duration_months' => 1,
            'price_snapshot' => json_encode(['amount_minor' => $totalMinor]), 'amount_minor' => $totalMinor, 'discount_minor' => 0, 'total_minor' => $totalMinor,
            'currency' => 'PKR', 'status' => $status, 'paid_at' => $status === 'successful' ? $createdAt : null, 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        if ($transactionId !== null) {
            DB::table('payment_submissions')->insert([
                'payment_order_id' => $id, 'user_id' => $member->id, 'attempt' => 1, 'method' => $method, 'account_snapshot' => json_encode(['account_title' => 'Baham Accounts']),
                'transaction_id' => $transactionId, 'proof_key' => 'payment-proofs/none.enc', 'proof_type' => 'jpg', 'proof_bytes' => 1,
                'status' => match ($status) {
                    'successful' => 'approved', 'rejected' => 'rejected', default => 'under_review'
                },
                'submitted_at' => $createdAt, 'created_at' => $createdAt, 'updated_at' => $createdAt,
            ]);
        }

        return DB::table('payment_orders')->find($id);
    }

    public function test_approval_issues_one_receipt_and_the_pdf_is_owner_only(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user(attributes: ['name' => 'Ayesha Khan']);
        $order = $this->approvedOrder($member, $admin);

        $receipt = DB::table('payment_receipts')->where('payment_order_id', $order->id)->first();
        $this->assertNotNull($receipt);
        $this->assertMatchesRegularExpression('/^BHM-RCP-\d{8}-[A-Z0-9]{6}$/', $receipt->receipt_number);
        $this->assertSame('Ayesha Khan', json_decode($receipt->snapshot, true)['member_name']);

        // A second approval attempt by another admin neither re-activates nor issues a second receipt.
        $submission = DB::table('payment_submissions')->where('payment_order_id', $order->id)->first();
        $this->actingAs($this->user(Role::Admin))->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1']);
        $this->assertSame(1, DB::table('payment_receipts')->count());

        $response = $this->actingAs($member)->get(route('member.payments.receipt', $order->reference));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment; filename="'.$receipt->receipt_number.'.pdf"', $response->headers->get('Content-Disposition'));
        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);
        foreach ([$receipt->receipt_number, $order->reference, 'TX-5001', 'Ayesha Khan', 'Basic membership', 'Easypaisa', 'PKR 1,500', 'Total paid'] as $text) {
            $this->assertStringContainsString($text, $pdf);
        }
        $this->assertStringNotContainsString('03111234567', $pdf, 'The receipt names the account title only.');
        $this->assertDatabaseHas('payment_events', ['payment_order_id' => $order->id, 'action' => 'receipt_downloaded']);

        $this->actingAs($this->user())->get(route('member.payments.receipt', $order->reference))->assertNotFound();
        $this->actingAs($admin)->get(route('member.payments.receipt', $order->reference))->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->get(route('member.payments.receipt', $order->reference))->assertForbidden();

        $open = $this->fixtureOrder($member, 'under_review', 300000, now()->toDateTimeString(), 'TX-OPEN');
        $this->actingAs($member)->get(route('member.payments.receipt', $open->reference))->assertNotFound();
    }

    public function test_history_filters_search_sort_and_stay_owner_scoped(): void
    {
        $member = $this->user();
        $other = $this->user();
        $old = $this->fixtureOrder($member, 'successful', 150000, '2026-11-02 08:00:00', 'JC-ALPHA-1');
        $mid = $this->fixtureOrder($member, 'rejected', 400000, '2026-12-05 08:00:00', 'EP-BRAVO-2', 'easypaisa');
        $new = $this->fixtureOrder($member, 'pending_payment', 300000, '2026-12-20 08:00:00');
        $foreign = $this->fixtureOrder($other, 'successful', 999900, '2026-12-21 08:00:00', 'JC-ALPHA-9');

        $this->actingAs($member)->get(route('member.payments', ['tab' => 'all']))->assertOk()
            ->assertSeeInOrder([$new->reference, $mid->reference, $old->reference])
            ->assertDontSee($foreign->reference)->assertDontSee('JC-ALPHA-9')->assertSee('3 results');

        // Receipts are issued for approved orders that predate receipts, then searchable.
        $receiptNumber = DB::table('payment_receipts')->where('payment_order_id', $old->id)->value('receipt_number');
        $this->assertNotNull($receiptNumber);
        $this->assertSame(0, DB::table('payment_receipts')->where('payment_order_id', $foreign->id)->count(), 'Another member\'s history is never touched.');

        $this->get(route('member.payments', ['tab' => 'all', 'q' => 'alpha']))->assertOk()->assertSee($old->reference)->assertDontSee($mid->reference)->assertDontSee($foreign->reference)->assertSee('1 result');
        $this->get(route('member.payments', ['tab' => 'all', 'q' => $receiptNumber]))->assertSee($old->reference)->assertDontSee($new->reference);
        $this->get(route('member.payments', ['tab' => 'all', 'status' => 'rejected']))->assertSee($mid->reference)->assertDontSee($old->reference)->assertSee('Remove filter: Rejected', false);
        $this->get(route('member.payments', ['tab' => 'all', 'method' => 'easypaisa']))->assertSee($mid->reference)->assertDontSee($old->reference);
        $this->get(route('member.payments', ['tab' => 'all', 'min' => 2000, 'max' => 3500]))->assertSee($new->reference)->assertDontSee($mid->reference)->assertDontSee($old->reference);
        $this->get(route('member.payments', ['tab' => 'all', 'from' => '2026-12-01', 'to' => '2026-12-10']))->assertSee($mid->reference)->assertDontSee($new->reference)->assertDontSee($old->reference);
        $this->get(route('member.payments', ['tab' => 'all', 'sort' => 'highest']))->assertSeeInOrder([$mid->reference, $new->reference, $old->reference]);
        $this->get(route('member.payments', ['tab' => 'all', 'sort' => 'oldest']))->assertSeeInOrder([$old->reference, $mid->reference, $new->reference]);
        $this->get(route('member.payments', ['tab' => 'all', 'per_page' => 10, 'page' => 2]))->assertOk()->assertDontSee($old->reference);
        $this->get(route('member.payments', ['tab' => 'all', 'q' => 'nothing-like-this']))->assertSee('No matching transactions');

        // Invalid filter values are ignored instead of failing or widening the scope.
        $this->get(route('member.payments', ['tab' => 'all', 'status' => 'hacked', 'per_page' => 999, 'min' => 'abc', 'sort' => 'drop', 'from' => '31/12/2026']))
            ->assertOk()->assertSee('3 results')->assertDontSee($foreign->reference);

        // The pending tab only lists open orders, and its badge counts them.
        $this->get(route('member.payments', ['tab' => 'pending', 'status' => 'successful']))->assertOk()
            ->assertSee($new->reference)->assertSee($mid->reference)->assertDontSee($old->reference);

        // Overview cards count only approved payments; refunds are not implemented yet.
        $this->get(route('member.payments'))->assertOk()->assertSee('Total refunded')->assertSee('Net spent')
            ->assertSee('<h2>'.__('member_payments.stats.paid').'</h2><strong dir="ltr">PKR 1,500</strong>', false)->assertDontSee('PKR 9,999')
            // The overview offers the membership plans; the transaction list is in its own tab (owner request 2026-12-26).
            ->assertSee(__('member_payments.plans_heading'))->assertDontSee(__('member_payments.recent'));

        $this->get(route('member.payments', ['tab' => 'receipts']))->assertOk()->assertSee($receiptNumber)->assertDontSee($mid->reference);
    }

    public function test_csv_export_is_owner_scoped_filtered_and_neutralises_formulas(): void
    {
        $member = $this->user();
        $other = $this->user();
        $this->fixtureOrder($member, 'under_review', 300000, '2026-12-05 08:00:00', '=HYPERLINK("http://example.test")');
        $paid = $this->fixtureOrder($member, 'successful', 150000, '2026-12-06 08:00:00', 'TX-PAID');
        $foreign = $this->fixtureOrder($other, 'successful', 150000, '2026-12-06 09:00:00', 'TX-FOREIGN');

        $response = $this->actingAs($member)->get(route('member.payments.export'));
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('attachment; filename=baham-payments-', $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF\"Order reference\",\"Transaction ID\",Service,", $csv);
        $this->assertStringContainsString($paid->reference, $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"http://example.test\"\")\"", $csv);
        $this->assertStringNotContainsString($foreign->reference, $csv);
        $this->assertStringNotContainsString('TX-FOREIGN', $csv);
        $this->assertStringContainsString('1500.00', $csv);

        $filtered = $this->get(route('member.payments.export', ['status' => 'successful']))->streamedContent();
        $this->assertStringContainsString('TX-PAID', $filtered);
        $this->assertStringNotContainsString('HYPERLINK', $filtered);

        $pendingOnly = $this->get(route('member.payments.export', ['tab' => 'pending']))->streamedContent();
        $this->assertStringNotContainsString('TX-PAID', $pendingOnly);

        $this->actingAs($this->user(Role::Admin))->get(route('member.payments.export'))->assertForbidden();
    }

    public function test_email_receipt_is_queued_once_per_window_and_only_for_the_owner(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $order = $this->approvedOrder($member, $admin);
        Notification::assertSentToTimes($member, PaymentEmail::class, 1);

        $this->actingAs($member)->post(route('member.payments.receipt.email', $order->reference))
            ->assertRedirect(route('member.payments.order', $order->reference))->assertSessionHas('toast');
        $this->post(route('member.payments.receipt.email', $order->reference))->assertSessionHas('toast_info');
        $this->assertSame(1, DB::table('payment_mail_outbox')->where('template', 'member_receipt')->count());
        $this->assertSame('sent', DB::table('payment_mail_outbox')->where('template', 'member_receipt')->value('status'));
        Notification::assertSentToTimes($member, PaymentEmail::class, 2);
        Notification::assertSentTo($member, PaymentEmail::class, function (PaymentEmail $mail) use ($member, $order) {
            if ($mail->template !== 'member_receipt') {
                return false;
            }
            $rendered = implode("\n", $mail->toMail($member)->introLines);

            return str_contains($rendered, (string) DB::table('payment_receipts')->value('receipt_number')) && str_contains($rendered, $order->reference);
        });

        $this->actingAs($this->user())->post(route('member.payments.receipt.email', $order->reference))->assertNotFound();
        $open = $this->fixtureOrder($member, 'under_review', 300000, now()->toDateTimeString(), 'TX-OPEN');
        $this->actingAs($member)->post(route('member.payments.receipt.email', $open->reference))->assertNotFound();
    }

    public function test_details_show_timeline_service_status_and_hide_admin_only_events(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $order = $this->approvedOrder($member, $admin);
        $submission = DB::table('payment_submissions')->where('payment_order_id', $order->id)->first();
        $this->actingAs($admin)->get(route('admin.payments.proof', $submission->id))->assertOk();
        $this->assertDatabaseHas('payment_events', ['payment_order_id' => $order->id, 'action' => 'proof_viewed']);

        $this->actingAs($member)->get(route('member.payments.order', $order->reference))->assertOk()
            ->assertSeeInOrder(['Timeline', 'Order created', 'Payment proof submitted (attempt 1)', 'Payment verified by Baham', 'Receipt issued'])
            ->assertSee('Service status')->assertSee('Active from')
            ->assertSee('Download receipt (PDF)')->assertSee('Email receipt')->assertSee('TX-5001')
            ->assertDontSee('proof_viewed');

        $waiting = $this->fixtureOrder($member, 'under_review', 300000, now()->toDateTimeString(), 'TX-WAIT');
        $this->get(route('member.payments.order', $waiting->reference))->assertOk()
            ->assertSee('Activates after Baham verifies the payment.')->assertDontSee('Download receipt (PDF)');
    }

    public function test_receipt_text_outside_the_pdf_fonts_falls_back_safely(): void
    {
        Notification::fake();
        $member = $this->user(attributes: ['name' => 'عائشہ خان']);
        $order = $this->approvedOrder($member, $this->user(Role::Admin));
        $pdf = $this->actingAs($member)->get(route('member.payments.receipt', $order->reference))->assertOk()->getContent();
        $this->assertStringContainsString('Baham member', $pdf);

        $this->assertSame('Caf'.chr(0xE9).' \\ (x)', ReceiptPdf::safeText('Café \\ (x)'));
        $this->assertSame('???', ReceiptPdf::safeText('خان'));
        $this->assertFalse(ReceiptPdf::isRepresentable('خان'));
        $this->assertTrue(ReceiptPdf::isRepresentable('Ayesha Khan?'));
    }

    public function test_history_shows_an_error_state_with_retry_when_it_cannot_load(): void
    {
        $member = $this->user();
        Schema::drop('payment_receipts');

        $this->actingAs($member)->get(route('member.payments', ['tab' => 'all']))->assertOk()
            ->assertSee('Unable to load')->assertSee('Retry');
    }
}

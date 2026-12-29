<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Billing\PaymentEmail;
use App\Modules\Billing\SendPaymentMail;
use App\Modules\Identity\Enums\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ManualPaymentsTest extends TestCase
{
    use RefreshDatabase;

    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        config(['identity.accounts_enabled' => true, 'mail.default' => 'smtp', 'payments.admin_alert_email' => null]);
        $this->storageRoot = sys_get_temp_dir().'/baham-payment-tests-'.Str::uuid();
        mkdir($this->storageRoot);
        config(['filesystems.disks.local.root' => $this->storageRoot]);
        Storage::forgetDisk('local');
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

    private function account(User $admin, array $overrides = []): int
    {
        $this->actingAs($admin)->post(route('admin.payment-accounts.store'), array_merge(['account_id' => 'new', 'method' => 'jazzcash', 'account_title' => 'Baham Marriage Bureau', 'account_number' => '03001234567'], $overrides))
            ->assertRedirect(route('admin.payment-accounts.index'));

        return (int) DB::table('payment_accounts')->max('id');
    }

    private function order(User $member, string $selection = 'standard:1'): object
    {
        $this->actingAs($member)->post(route('member.payments.store'), ['selection' => $selection, 'terms' => '1', 'amount_minor' => 100, 'total_minor' => 1])->assertRedirect();

        return DB::table('payment_orders')->where('user_id', $member->id)->latest('id')->first();
    }

    private function submit(User $member, object $order, int $accountId, string $transactionId = 'TX-1001', ?UploadedFile $proof = null)
    {
        return $this->actingAs($member)->post(route('member.payments.submit', $order->reference), [
            'payment_account_id' => $accountId, 'transaction_id' => $transactionId, 'sender' => '0300 7654321', 'proof' => $proof ?? $this->image(),
        ]);
    }

    public function test_order_price_comes_from_the_server_and_client_amounts_are_ignored(): void
    {
        $member = $this->user();
        $order = $this->order($member, 'premium:3');
        $this->assertSame(1100000, (int) $order->total_minor);
        $this->assertSame(1100000, (int) $order->amount_minor);
        $this->assertSame('pending_payment', $order->status);
        $this->assertMatchesRegularExpression('/^BHM-ORD-\d{8}-[A-Z0-9]{6}$/', $order->reference);
        $this->assertSame(1100000, json_decode($order->price_snapshot, true)['amount_minor']);

        $this->post(route('member.payments.store'), ['selection' => 'basic:6', 'terms' => '1'])->assertSessionHasErrors('plan');
        $this->post(route('member.payments.store'), ['selection' => 'gold:1', 'terms' => '1'])->assertSessionHasErrors('selection');
        $this->post(route('member.payments.store'), ['selection' => 'basic:1'])->assertSessionHasErrors('terms');
        // An open order is reused instead of creating a second one.
        $this->post(route('member.payments.store'), ['selection' => 'basic:1', 'terms' => '1'])->assertRedirect(route('member.payments.order', $order->reference));
        $this->assertSame(1, DB::table('payment_orders')->where('user_id', $member->id)->count());
    }

    public function test_full_review_flow_notifies_and_activates_membership_once(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $secondAdmin = $this->user(Role::Admin);
        $member = $this->user();
        $accountId = $this->account($admin);
        $order = $this->order($member);

        $this->actingAs($member)->get(route('member.payments.order', $order->reference))->assertOk()
            ->assertSee('03001234567')->assertSee('Baham Marriage Bureau')->assertSee($order->reference)->assertSee('PKR 3,000');
        $this->submit($member, $order, $accountId)->assertRedirect(route('member.payments.order', $order->reference))->assertSessionHasNoErrors();

        $submission = DB::table('payment_submissions')->first();
        $this->assertSame('under_review', $submission->status);
        $this->assertSame('under_review', DB::table('payment_orders')->value('status'));
        $this->assertNotSame('0300 7654321', $submission->sender);
        $this->assertSame(0, DB::table('member_subscriptions')->count(), 'Uploading proof must never activate a service.');
        $this->assertSame(2, DB::table('admin_notifications')->where('event', 'payment_proof_submitted')->count());
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $member->id, 'event' => 'payment_submitted']);
        Notification::assertSentTo([$admin, $secondAdmin], PaymentEmail::class, fn ($mail) => $mail->template === 'admin_proof_submitted');
        $this->assertSame(2, DB::table('payment_mail_outbox')->where('status', 'sent')->count());

        // Only one proof can be under review per order.
        $this->submit($member, $order, $accountId, 'TX-1002')->assertSessionHasErrors('proof');

        $this->actingAs($admin)->get(route('admin.payments.index'))->assertOk()->assertSee($order->reference)->assertSee('TX-1001');
        $this->get(route('admin.payments.show', $submission->id))->assertOk()->assertSee('0300 7654321')->assertSee('I checked that this money arrived in our account.');
        $this->get(route('admin.payments.proof', $submission->id))->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->post(route('admin.payments.approve', $submission->id), [])->assertSessionHasErrors('funds_confirmed');
        $this->assertSame(0, DB::table('member_subscriptions')->count());

        $this->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1'])->assertRedirect(route('admin.payments.show', $submission->id));
        $this->actingAs($secondAdmin)->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1'])->assertSessionHas('toast_info');
        $this->assertSame(1, DB::table('member_subscriptions')->count());
        $subscription = DB::table('member_subscriptions')->first();
        $this->assertSame('standard', $subscription->plan_code);
        $this->assertSame('successful', DB::table('payment_orders')->value('status'));
        $this->assertSame(1, DB::table('payment_events')->where('action', 'payment_approved')->count());
        $this->assertSame(0, DB::table('admin_notifications')->whereNull('read_at')->count());
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $member->id, 'event' => 'payment_approved']);
        Notification::assertSentToTimes($member, PaymentEmail::class, 1);

        $this->actingAs($member)->get(route('member.membership'))->assertOk()->assertSee('Your paid membership is active until');
        $this->get(route('member.payments'))->assertOk()->assertSee('PKR 3,000')->assertSee('Successful');
    }

    public function test_rejection_activates_nothing_and_transaction_ids_cannot_be_reused_elsewhere(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $other = $this->user();
        $accountId = $this->account($admin);
        $order = $this->order($member);
        $this->submit($member, $order, $accountId, 'abc 123')->assertSessionHasNoErrors();
        $submission = DB::table('payment_submissions')->first();

        $this->actingAs($admin)->post(route('admin.payments.reject', $submission->id), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.payments.reject', $submission->id), ['reason' => 'Amount not received in the account.'])->assertRedirect();
        $this->assertSame(0, DB::table('member_subscriptions')->count());
        $this->assertSame('rejected', DB::table('payment_orders')->value('status'));
        $this->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1'])->assertSessionHasErrors('decision');
        $this->assertSame(0, DB::table('member_subscriptions')->count());
        $this->assertDatabaseHas('member_notifications', ['recipient_id' => $member->id, 'event' => 'payment_rejected']);

        $this->actingAs($member)->get(route('member.payments.order', $order->reference))->assertOk()->assertSee('Amount not received in the account.');
        // Same transaction ID (normalised) can be corrected and resubmitted on the same order...
        $this->submit($member, $order, $accountId, 'ABC-123')->assertSessionHasNoErrors();
        $this->assertSame(2, DB::table('payment_submissions')->count());
        // ...but not on another member's order.
        $otherOrder = $this->order($other);
        $this->submit($other, $otherOrder, $accountId, 'abc123')->assertSessionHasErrors('transaction_id');
        $this->assertSame('pending_payment', DB::table('payment_orders')->where('id', $otherOrder->id)->value('status'));
    }

    public function test_members_cannot_access_other_records_and_non_admins_cannot_review(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $intruder = $this->user();
        $agent = $this->user(Role::Agent);
        $accountId = $this->account($admin);
        $order = $this->order($member);
        $this->submit($member, $order, $accountId)->assertSessionHasNoErrors();
        $submission = DB::table('payment_submissions')->first();

        $this->actingAs($intruder)->get(route('member.payments.order', $order->reference))->assertNotFound();
        $this->get(route('member.payments.proof', [$order->reference, $submission->id]))->assertNotFound();
        $this->post(route('member.payments.cancel', $order->reference))->assertNotFound();
        $this->get(route('member.payments'))->assertOk()->assertDontSee($order->reference);
        $this->actingAs($member)->get(route('member.payments.proof', [$order->reference, $submission->id]))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        foreach ([$member, $agent] as $actor) {
            $this->actingAs($actor)->get(route('admin.payments.index'))->assertForbidden();
            $this->get(route('admin.payments.proof', $submission->id))->assertForbidden();
            $this->post(route('admin.payments.approve', $submission->id), ['funds_confirmed' => '1'])->assertForbidden();
            $this->post(route('admin.payment-accounts.store'), ['method' => 'jazzcash', 'account_title' => 'X', 'account_number' => '1'])->assertForbidden();
        }
        $this->actingAs($admin)->get(route('member.payments'))->assertForbidden();
        $this->assertSame(0, DB::table('member_subscriptions')->count());
        auth()->logout();
        $this->get(route('member.payments'))->assertForbidden();
    }

    public function test_accounts_are_audited_and_transactions_keep_the_details_used(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $accountId = $this->account($admin);
        $this->post(route('admin.payment-accounts.store'), ['account_id' => 'new', 'method' => 'bank_transfer', 'account_title' => 'Baham', 'account_number' => '123'])->assertSessionHasErrors('bank_name');
        $order = $this->order($member);
        $this->submit($member, $order, $accountId)->assertSessionHasNoErrors();

        $this->actingAs($admin)->put(route('admin.payment-accounts.update', $accountId), ['account_id' => $accountId, 'method' => 'jazzcash', 'account_title' => 'Baham Marriage Bureau', 'account_number' => '03119998888'])->assertRedirect();
        $this->assertSame('03001234567', json_decode(DB::table('payment_submissions')->value('account_snapshot'), true)['account_number']);
        $this->post(route('admin.payment-accounts.status', $accountId), ['active' => '0'])->assertRedirect();
        $this->assertSame(['created', 'updated', 'deactivated'], DB::table('payment_account_events')->where('payment_account_id', $accountId)->orderBy('id')->pluck('action')->all());
        $this->assertSame(['account_number'], json_decode(DB::table('payment_account_events')->where('action', 'updated')->value('changes'), true)['fields']);

        $second = $this->user();
        $secondOrder = $this->order($second);
        $this->actingAs($second)->get(route('member.payments.order', $secondOrder->reference))->assertOk()->assertDontSee('03119998888')->assertSee(__('member_payments.no_accounts'))
            // With no account listed the member can still send their payment details, naming the method used (owner decision 2026-12-26).
            ->assertSee('name="method"', false)->assertSee('name="transaction_id"', false)->assertDontSee('name="payment_account_id"', false);
        $this->submit($second, $secondOrder, $accountId, 'TX-9')->assertSessionHasErrors('payment_account_id');
    }

    public function test_proof_files_are_validated_and_pdfs_are_download_only(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $accountId = $this->account($admin);
        $order = $this->order($member);

        $this->submit($member, $order, $accountId, 'TX-1', UploadedFile::fake()->createWithContent('receipt.png', 'not an image'))->assertSessionHasErrors('proof');
        $this->submit($member, $order, $accountId, 'TX-1', UploadedFile::fake()->createWithContent('receipt.pdf', '<html>fake</html>'))->assertSessionHasErrors('proof');
        $this->assertSame(0, DB::table('payment_submissions')->count());
        $this->assertSame(0, DB::table('payment_transaction_claims')->count());

        $this->submit($member, $order, $accountId, 'TX-1', UploadedFile::fake()->createWithContent('receipt.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"))->assertSessionHasNoErrors();
        $submission = DB::table('payment_submissions')->first();
        $this->assertSame('pdf', $submission->proof_type);
        $this->assertStringNotContainsString('%PDF', Storage::disk('local')->get($submission->proof_key));
        $this->actingAs($admin)->get(route('admin.payments.proof', $submission->id))->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Content-Disposition', 'attachment; filename="'.$order->reference.'-proof-1.pdf"');
        $this->assertDatabaseHas('payment_events', ['payment_submission_id' => $submission->id, 'action' => 'proof_viewed', 'actor_id' => $admin->id]);
    }

    public function test_unpaid_orders_expire_but_orders_under_review_do_not(): void
    {
        Notification::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $other = $this->user();
        $accountId = $this->account($admin);
        $unpaid = $this->order($member);
        $reviewed = $this->order($other);
        $this->submit($other, $reviewed, $accountId)->assertSessionHasNoErrors();

        $this->travel(49)->hours();
        $this->artisan('baham:payment-mail')->assertSuccessful();
        $this->assertSame('expired', DB::table('payment_orders')->where('id', $unpaid->id)->value('status'));
        $this->assertSame('under_review', DB::table('payment_orders')->where('id', $reviewed->id)->value('status'));
        $this->submit($member, $unpaid, $accountId, 'TX-late')->assertSessionHasErrors('proof');
        $this->actingAs($member)->get(route('member.payments.order', $unpaid->reference))->assertOk()->assertSee('Start new payment');
    }

    public function test_cancel_only_affects_unpaid_orders(): void
    {
        $member = $this->user();
        $order = $this->order($member);
        $this->actingAs($member)->post(route('member.payments.cancel', $order->reference))->assertRedirect();
        $this->assertSame('cancelled', DB::table('payment_orders')->value('status'));
        $this->post(route('member.payments.cancel', $order->reference))->assertSessionHasErrors('order');
        $this->assertSame(['order_created', 'order_cancelled'], DB::table('payment_events')->orderBy('id')->pluck('action')->all());
    }

    public function test_admin_email_is_queued_after_commit_and_sent_only_once(): void
    {
        Queue::fake();
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        config(['payments.admin_alert_email' => 'alerts@example.test']);
        $accountId = $this->account($admin);
        $order = $this->order($member);
        $this->submit($member, $order, $accountId)->assertSessionHasNoErrors();

        Queue::assertPushed(SendPaymentMail::class, 1);
        $outbox = DB::table('payment_mail_outbox')->first();
        $this->assertSame('alerts@example.test', $outbox->recipient_email);
        $this->assertSame('pending', $outbox->status);
        $this->assertSame(1, DB::table('admin_notifications')->count(), 'The dashboard notification is saved even before email is sent.');

        Notification::fake();
        (new SendPaymentMail($outbox->id))->handle();
        (new SendPaymentMail($outbox->id))->handle();
        Notification::assertSentOnDemandTimes(PaymentEmail::class, 1);
        $this->assertSame('sent', DB::table('payment_mail_outbox')->value('status'));
    }

    public function test_mail_failure_keeps_the_submission_and_dashboard_notification(): void
    {
        $admin = $this->user(Role::Admin);
        $member = $this->user();
        $accountId = $this->account($admin);
        $order = $this->order($member);
        config(['mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $this->submit($member, $order, $accountId)->assertSessionHasNoErrors();
        $this->assertSame('under_review', DB::table('payment_orders')->value('status'));
        $this->assertSame(1, DB::table('admin_notifications')->count());
        $this->assertNotSame('sent', DB::table('payment_mail_outbox')->value('status'));
    }
}

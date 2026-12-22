<?php

use App\Livewire\Log\EmailLogTable;
use App\Mail\AppointmentMail;
use App\Models\EmailLog;
use App\Services\TenantService;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Support\PosWorld;

/**
 * The Email Log records the sending side of every message (From, the mail server,
 * the attached files) and shows it in a compact header above the message.
 */
beforeEach(function (): void {
    Storage::fake('local');
    config(['mail.default' => 'array', 'mail.from.address' => 'reports@school.qa', 'mail.from.name' => 'Newrest Gulf']);
    $this->world = PosWorld::create();
    app(TenantService::class)->setCurrentTenant($this->world->tenant);
});

it('records the sender, the mail server and the attachments of a sent email', function (): void {
    $log = EmailLog::create(['module' => 'student_pre_order', 'type' => 'pre_order_report', 'to_email' => 'cook@school.qa', 'subject' => 'Pre-orders', 'status' => 'queued']);

    Mail::to('cook@school.qa')->send(new AppointmentMail(
        subjectLine: 'Pre-orders',
        bodyHtml: '<p>Hello</p>',
        logId: $log->id,
        files: ['pre-orders-2026-11-16.xlsx' => str_repeat('x', 2048)],
    ));

    $log->refresh();
    expect($log->status)->toBe('sent')
        ->and($log->from_email)->toBe('reports@school.qa')
        ->and($log->from_name)->toBe('Newrest Gulf')
        ->and($log->fromLabel())->toBe('Newrest Gulf <reports@school.qa>')
        ->and($log->sent_via)->toBe('Default mail server · array')
        ->and($log->attachments)->toEqualCanonicalizing([['name' => 'pre-orders-2026-11-16.xlsx', 'size' => 2048, 'path' => "email-attachments/{$this->world->tenant->id}/{$log->id}/0-pre-orders-2026-11-16.xlsx"]])
        ->and(Storage::disk('local')->get($log->attachments[0]['path']))->toBe(str_repeat('x', 2048));
});

it('lets staff with the email log open an attachment exactly as it was sent', function (): void {
    $log = EmailLog::create(['module' => 'student_pre_order', 'type' => 'pre_order_report', 'to_email' => 'cook@school.qa', 'subject' => 'Pre-orders', 'status' => 'queued']);
    Mail::to('cook@school.qa')->send(new AppointmentMail(subjectLine: 'Pre-orders', bodyHtml: '<p>Hello</p>', logId: $log->id, files: ['report.xlsx' => 'excel-bytes']));
    $url = $this->world->url(route('log::email_attachment', ['emailLog' => $log->id, 'index' => 0], false));

    $this->actingAs($this->world->user)->get($url)->assertForbidden();

    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'log.email', 'guard_name' => 'web']));
    app(Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $response = $this->actingAs($this->world->user->fresh())->get($url)->assertOk()->assertDownload('report.xlsx');
    expect($response->streamedContent())->toBe('excel-bytes');

    $this->actingAs($this->world->user->fresh())
        ->get($this->world->url(route('log::email_attachment', ['emailLog' => $log->id, 'index' => 3], false)))
        ->assertNotFound();
});

it('shows From, Sent by and the attached files in the log preview', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'log.email', 'guard_name' => 'web']));
    $log = EmailLog::create([
        'module' => 'student_pre_order', 'type' => 'pre_order_report', 'to_email' => 'cook@school.qa', 'subject' => 'Pre-orders for Monday',
        'from_email' => 'reports@school.qa', 'from_name' => 'Newrest Gulf', 'sent_via' => 'Company SMTP · smtp.office365.com',
        'attachments' => [['name' => 'pre-orders-2026-11-16.xlsx', 'size' => 9216]], 'body' => '<p>Hello</p>', 'status' => 'sent', 'sent_at' => now(),
    ]);

    Livewire::actingAs($this->world->user)->test(EmailLogTable::class)
        ->call('preview', $log->id)
        ->assertSee('Newrest Gulf')
        ->assertSee('<reports@school.qa>')
        ->assertSee('System (automatic)')
        ->assertSee('Company SMTP · smtp.office365.com')
        ->assertSee('pre-orders-2026-11-16.xlsx')
        ->assertSee('9 KB');
});

it('shows the sender of a message that is still queued', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'log.email', 'guard_name' => 'web']));
    $log = EmailLog::create(['module' => 'student_pre_order', 'type' => 'pre_order_report', 'to_email' => 'cook@school.qa', 'subject' => 'Pre-orders', 'body' => '<p>Hi</p>', 'status' => 'queued']);

    expect($log->fromLabel())->toBe('Newrest Gulf <reports@school.qa>')
        ->and($log->sent_via)->toBe('Default mail server · array');

    Livewire::actingAs($this->world->user)->test(EmailLogTable::class)
        ->call('preview', $log->id)
        ->assertSee('Newrest Gulf')
        ->assertSee('<reports@school.qa>')
        ->assertDontSee('Not recorded for this message');
});

it('shows a queued message inside the same branded wrapper as a sent one', function (): void {
    $queued = EmailLog::create(['module' => 'student_pre_order', 'type' => 'pre_order_report', 'to_email' => 'cook@school.qa', 'subject' => 'Pre-orders', 'body' => '<p>Hello Rahees,</p>', 'status' => 'queued']);
    $sent = EmailLog::create(['module' => 'general', 'type' => 'general', 'to_email' => 'cook@school.qa', 'subject' => 'Sent', 'body' => '<!DOCTYPE html><html><body><p>As delivered</p></body></html>', 'status' => 'sent']);

    expect($queued->previewHtml())->toContain('<html')
        ->toContain('<p>Hello Rahees,</p>')
        ->toContain('You received this because the pre-order report email is switched on in your employee profile.')
        ->and($sent->previewHtml())->toBe('<!DOCTYPE html><html><body><p>As delivered</p></body></html>');
});

it('says the sender was not recorded for older messages', function (): void {
    $this->world->user->givePermissionTo(Permission::firstOrCreate(['name' => 'log.email', 'guard_name' => 'web']));
    $log = EmailLog::create(['module' => 'general', 'type' => 'general', 'to_email' => 'old@school.qa', 'subject' => 'Old', 'body' => '<p>Hi</p>', 'status' => 'sent', 'sent_at' => now()]);
    EmailLog::withoutGlobalScopes()->whereKey($log->id)->update(['from_email' => null, 'from_name' => null]);

    Livewire::actingAs($this->world->user)->test(EmailLogTable::class)
        ->call('preview', $log->id)
        ->assertSee('Not recorded for this message');
});

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetNotificationTest extends TestCase
{
    public function test_user_sends_the_custom_reset_notification(): void
    {
        Notification::fake();
        $user = new User(['email' => 'reset@example.com']);

        $user->sendPasswordResetNotification('reset-token');

        Notification::assertSentTo($user, ResetPassword::class, fn ($notification) => $notification->token === 'reset-token');
    }

    public function test_reset_email_uses_italian_copy_shared_layout_and_the_reset_url(): void
    {
        config(['mail.default' => 'array', 'auth.passwords.users.expire' => 45]);
        $user = new User(['email' => 'reset+test@example.com']);
        $notification = new ResetPassword('reset-token');
        $mail = $notification->toMail($user);

        $this->assertSame('Reimposta la tua password', $mail->subject);
        $this->assertSame('emails.reset-password', $mail->view);
        $this->assertSame(route('password.reset', [
            'token' => 'reset-token',
            'email' => $user->email,
        ]), $mail->viewData['resetUrl']);

        $user->notify($notification);

        $sent = Mail::mailer()->getSymfonyTransport()->messages()->last();
        $html = $sent->getOriginalMessage()->getHtmlBody();
        $this->assertStringContainsString('<html lang="it">', $html);
        $this->assertStringContainsString('Reimposta la password', $html);
        $this->assertStringContainsString('45 minuti', $html);
        $this->assertStringContainsString('cid:', $html);
        $this->assertStringContainsString(e($mail->viewData['resetUrl']), $html);
    }
}

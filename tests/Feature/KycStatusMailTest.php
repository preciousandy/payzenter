<?php

namespace Tests\Feature;

use App\Mail\KycStatusMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class KycStatusMailTest extends TestCase
{
    public function test_kyc_approved_mail_renders_and_sends_properly(): void
    {
        Mail::fake();

        $user = new User([
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.com',
        ]);

        Mail::to($user->email)->send(new KycStatusMail($user, 'approved'));

        Mail::assertSent(KycStatusMail::class, function (KycStatusMail $mail) use ($user) {
            $rendered = $mail->render();
            $envelope = $mail->envelope();

            return $mail->hasTo($user->email)
                && $mail->status === 'approved'
                && str_contains($envelope->subject, 'Approved')
                && str_contains($rendered, 'Your KYC Verification Has Been Approved')
                && str_contains($rendered, 'Hello Jane');
        });
    }

    public function test_kyc_rejected_mail_renders_reason_and_sends_properly(): void
    {
        Mail::fake();

        $user = new User([
            'first_name' => 'John',
            'last_name' => 'Smith',
            'email' => 'john@example.com',
        ]);

        $rejectionReason = 'Your ID card image is blurry. Please upload a clearer photo.';

        Mail::to($user->email)->send(new KycStatusMail($user, 'rejected', $rejectionReason));

        Mail::assertSent(KycStatusMail::class, function (KycStatusMail $mail) use ($user, $rejectionReason) {
            $rendered = $mail->render();
            $envelope = $mail->envelope();

            return $mail->hasTo($user->email)
                && $mail->status === 'rejected'
                && $mail->reason === $rejectionReason
                && str_contains($envelope->subject, 'Rejected')
                && str_contains($rendered, 'Your KYC Verification Was Rejected')
                && str_contains($rendered, $rejectionReason)
                && str_contains($rendered, 'Hello John');
        });
    }
}

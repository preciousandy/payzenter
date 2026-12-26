<?php

namespace App\Livewire\Admin;

use App\Mail\UsersMessageMail;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class EmailCenter extends Component
{
    use LivewireAlert;

    public $mode = 'single';

    public $to_email;
    public $audience = 'merchants';

    public $subject;
    public $message;

    public function sendSingle()
    {
        $validated = $this->validate([
            'to_email' => 'required|email',
            'subject' => 'required|string|max:150',
            'message' => 'required|string',
        ]);

        $email = trim((string) $validated['to_email']);

        try {
            Mail::to($email)->send(new UsersMessageMail($validated['subject'], $validated['message']));
            $this->alert('success', 'Email sent successfully to ' . $email);
        } catch (\Throwable $e) {
            Log::error('EmailCenter single send failed', [
                'email' => $email,
                'subject' => $validated['subject'],
                'error' => $e->getMessage(),
            ]);

            $this->alert('error', 'Failed to send email: ' . $e->getMessage());
        }
    }

    public function sendBulk()
    {
        $validated = $this->validate([
            'audience' => 'required|in:merchants,all',
            'subject' => 'required|string|max:150',
            'message' => 'required|string',
        ]);

        @set_time_limit(300);

        $query = User::query()
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if ($validated['audience'] === 'merchants') {
            $query->whereNotNull('merchant_id');
        }

        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $lastError = null;
        $seenEmails = [];

        $query->orderBy('id')->chunkById(100, function ($users) use (&$sent, &$failed, &$skipped, &$lastError, &$seenEmails, $validated) {
            foreach ($users as $user) {
                $email = strtolower(trim((string) $user->email));

                if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || isset($seenEmails[$email])) {
                    $skipped++;
                    continue;
                }

                $seenEmails[$email] = true;

                try {
                    Mail::to($email)->send(new UsersMessageMail($validated['subject'], $validated['message']));
                    $sent++;
                } catch (\Throwable $e) {
                    $failed++;
                    $lastError = $e->getMessage();

                    Log::warning('EmailCenter bulk recipient failed (continuing batch)', [
                        'user_id' => $user->id,
                        'email' => $email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        });

        if ($sent > 0 && $failed === 0) {
            $this->alert('success', "Bulk email sent successfully ({$sent} recipients).");
        } elseif ($sent > 0 && $failed > 0) {
            $this->alert('warning', "Bulk email finished: {$sent} sent, {$failed} failed (invalid/rejected addresses were skipped).");
        } elseif ($failed > 0) {
            $this->alert('error', "Bulk email failed ({$failed} failed). Error: " . \Illuminate\Support\Str::limit((string) $lastError, 140));
        } else {
            $this->alert('warning', 'No valid recipient emails found for the selected audience.');
        }
    }

    public function render()
    {
        return view('livewire.admin.email-center')->title('Email Center');
    }
}

<?php

namespace App\Livewire\Users;

use App\Services\OTPService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

class ChangeTansferPin extends Component
{
    use LivewireAlert;

    public $user;

    public $current_pin, $pin, $confirm_pin;

    public bool $verifiedViaEmail = false;
    public bool $showOtpStep = false;
    public $otp_code;

    public function mount()
    {
        $this->user = auth()->user();

        // If user just verified via email OTP (e.g. forgot PIN / otp.verify flow) or has no PIN yet,
        // skip asking for the old PIN and only ask for New PIN & Confirm New PIN.
        $this->verifiedViaEmail = (bool) Session::get('otp_verified', false) || empty($this->user->pin);
    }

    public function sendResetCode()
    {
        $otpService = new OTPService();
        $response = $otpService->generateOTP($this->user->email);

        if (($response['status'] ?? null) === 'error') {
            return $this->alert('error', $response['message'] ?? 'Unable to send verification code.');
        }

        $this->showOtpStep = true;
        $this->otp_code = '';
        $this->alert('success', 'A 6-digit verification code has been sent to your email.');
    }

    public function verifyResetCode()
    {
        $this->validate([
            'otp_code' => 'required|numeric|digits:6',
        ]);

        $otpService = new OTPService();
        $response = $otpService->verifyOTP($this->user->email, $this->otp_code);

        if (($response['status'] ?? null) === 'error') {
            return $this->addError('otp_code', $response['message'] ?? 'Invalid or expired code.');
        }

        Session::put('otp_verified', true);
        $this->verifiedViaEmail = true;
        $this->showOtpStep = false;
        $this->otp_code = '';
        $this->resetValidation();

        $this->alert('success', 'Email verified! Please enter your new Transaction PIN.');
    }

    public function update()
    {
        $rules = [
            'pin' => 'required|numeric|digits:4',
            'confirm_pin' => 'required|numeric|digits:4|same:pin',
        ];

        if (!$this->verifiedViaEmail) {
            $rules['current_pin'] = 'required|numeric|digits:4';
        }

        $this->validate($rules);

        if (!$this->verifiedViaEmail && !Hash::check($this->current_pin, $this->user->pin)) {
            return $this->addError('current_pin', 'Incorrect PIN');
        }

        $this->user->pin = Hash::make($this->confirm_pin);
        $this->user->save();

        // Clear one-time email OTP reset flag after updating PIN
        Session::forget('otp_verified');

        return $this->flash('success', 'Transaction PIN updated successfully!', [], route('profile'));
    }

    public function render()
    {
        return view('livewire.users.change-tansfer-pin')->title('Change Transaction PIN');
    }
}

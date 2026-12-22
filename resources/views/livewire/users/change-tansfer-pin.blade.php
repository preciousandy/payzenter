<div class="bg-white">
    <section class="px-4 p-6 max-w-3xl min-h-screen">
        <header>
            <h2 class="text-lg lg:text-xl lg:font-semibold font-medium text-gray-900 dark:text-gray-100">
                {{ $verifiedViaEmail ? __('Reset Transaction PIN') : __('Update Transaction PIN') }}
            </h2>
            @if ($verifiedViaEmail)
                <p class="mt-1 text-sm text-emerald-700">
                    Email verified. Enter your new 4-digit transaction PIN below.
                </p>
            @endif
        </header>

        @if ($showOtpStep && !$verifiedViaEmail)
            <form method="post" wire:submit.prevent="verifyResetCode" class="mt-6 lg:mt-8 space-y-4 lg:space-y-6 bg-gray-50 border border-gray-200 rounded-xl p-5">
                @csrf
                <div>
                    <p class="text-sm text-gray-700">
                        We sent a 6-digit verification code to <span class="font-semibold">{{ $user->email }}</span>. Enter it below to reset your Transaction PIN without your old PIN.
                    </p>
                </div>

                <div>
                    <x-input-label for="otp_code" :value="__('Email Verification Code')" />
                    <x-text-input id="otp_code" wire:model.defer="otp_code" type="number" class="mt-1 block w-full" placeholder="Enter 6-digit code" required />
                    <x-input-error class="mt-2" :messages="$errors->get('otp_code')" />
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <x-primary-button class="rounded-xl">{{ __('Verify Code') }}</x-primary-button>
                    <button type="button" wire:click="sendResetCode" class="text-sm font-medium text-indigo-600 hover:text-indigo-800 underline">
                        Resend code
                    </button>
                    <button type="button" wire:click="$set('showOtpStep', false)" class="text-sm font-medium text-gray-500 hover:text-gray-700">
                        Cancel
                    </button>
                </div>
            </form>
        @else
            <form method="post" wire:submit.prevent="update" class="mt-6 lg:mt-8 space-y-4 lg:space-y-6">
                @csrf

                @if (!$verifiedViaEmail)
                    <div>
                        <div class="flex items-center justify-between">
                            <x-input-label for="update_password_current_password" :value="__('Current PIN')" />
                            <button type="button" wire:click="sendResetCode" class="text-xs font-semibold text-indigo-600 hover:text-indigo-800 underline">
                                Forgot Transaction PIN?
                            </button>
                        </div>
                        <x-text-input id="update_password_current_password" wire:model.defer="current_pin" type="number" class="mt-1 block w-full" autocomplete="current-password" required />
                        <x-input-error class="mt-2" :messages="$errors->get('current_pin')" />
                    </div>
                @endif

                <div>
                    <x-input-label for="update_password_password" :value="__('New PIN')" />
                    <x-text-input id="update_password_password" wire:model.defer="pin" type="number" class="mt-1 block w-full" autocomplete="new-password" required />
                    <x-input-error class="mt-2" :messages="$errors->get('pin')" />
                </div>

                <div>
                    <x-input-label for="update_password_password_confirmation" :value="__('Confirm New PIN')" />
                    <x-text-input id="update_password_password_confirmation" wire:model.defer="confirm_pin" type="number" class="mt-1 block w-full" autocomplete="new-password" required />
                    <x-input-error class="mt-2" :messages="$errors->get('confirm_pin')" />
                </div>

                <div class="">
                    <x-primary-button class="w-full rounded-xl lg:w-80">
                        {{ $verifiedViaEmail ? __('Set New Transaction PIN') : __('Update Transaction PIN') }}
                    </x-primary-button>
                </div>
            </form>
        @endif
    </section>
</div>

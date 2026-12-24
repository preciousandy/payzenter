<?php

namespace App\Livewire\Gateway;

use Livewire\Component;

class Documentation extends Component
{
    public function render()
    {
        $view = view('livewire.gateway.documentation', [
            'enableFlutterwave' => \App\Helpers\SettingHelper::isFlutterwaveEnabled(),
            'enablePalmPay' => \App\Helpers\SettingHelper::isPalmPayEnabled(),
            'enableUdara360' => \App\Helpers\SettingHelper::isUdara360Enabled(),
            'enableHopePsb' => \App\Helpers\SettingHelper::isHopePsbEnabled(),
        ])->title('Developer API');

        if (!auth()->check()) {
            $view->layout('layouts.guest');
        }

        return $view;
    }
}


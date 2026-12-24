<div class="p-4 max-w-7xl mx-auto space-y-6">
    <x-loading-spinner wire:target="generate" />

    <!-- Top Card: Virtual Bank Accounts Header -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold text-gray-900">Virtual Bank Accounts</h2>
                <p class="text-sm text-gray-500 mt-0.5">Dedicated virtual bank accounts for accepting payments and bank transfers</p>
            </div>
            <div class="flex items-center gap-2">
                @if($palmpayEnabled)
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-emerald-100 text-emerald-800">
                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        PalmPay Enabled
                    </span>
                @endif
                @if($udaraEnabled)
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Udara360 Enabled
                    </span>
                @endif
                @if(!empty($hopeEnabled))
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-amber-100 text-amber-800">
                        <svg class="w-3.5 h-3.5 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Hope PSB Enabled
                    </span>
                @endif
                @if(!$palmpayEnabled && !$udaraEnabled && empty($hopeEnabled) && !$flwEnabled)
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-rose-100 text-rose-800">
                        Virtual Accounts Disabled by Admin
                    </span>
                @endif
            </div>
        </div>
    </div>

    <!-- All Customer & API Virtual Accounts Table -->
    <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="px-6 py-4 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-gray-900">All Created Virtual Accounts</h3>
                <p class="text-xs text-gray-500">Accounts generated for customers via API or checkout</p>
            </div>
            <span class="text-xs font-medium text-gray-500 bg-gray-100 px-3 py-1 rounded-full w-fit">
                Total: {{ $allAccounts->total() }}
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-left text-sm">
                <thead class="bg-gray-50 text-gray-600 font-semibold text-xs uppercase tracking-wider">
                    <tr>
                        <th class="px-6 py-3">Account Details</th>
                        <th class="px-6 py-3">Bank</th>
                        <th class="px-6 py-3">Customer / Email</th>
                        <th class="px-6 py-3">Provider</th>
                        <th class="px-6 py-3">Created</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 bg-white font-medium text-gray-800">
                    @forelse($allAccounts as $acc)
                        <tr class="hover:bg-gray-50/80 transition">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-2">
                                    <span class="font-mono font-bold text-gray-900 text-sm tracking-wide">{{ $acc->account_number }}</span>
                                    <button onclick="navigator.clipboard.writeText('{{ $acc->account_number }}'); alert('Copied {{ $acc->account_number }}!');" class="text-gray-400 hover:text-indigo-600 transition" title="Copy Account Number">
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"></path></svg>
                                    </button>
                                </div>
                                <div class="text-xs text-gray-500 font-normal mt-0.5">{{ $acc->account_name }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <span class="font-semibold text-gray-900">{{ $acc->bank_name ?? 'Virtual Bank' }}</span>
                                @if($acc->bank_code)
                                    <div class="text-xs font-mono text-gray-400">{{ $acc->bank_code }}</div>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-xs font-semibold text-gray-900">{{ $acc->customer_email ?? 'N/A' }}</div>
                                <div class="text-xs text-gray-500 font-mono">{{ $acc->customer_phone ?? 'N/A' }}</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                @if(strtolower($acc->provider ?? '') === 'palmpay')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        PalmPay
                                    </span>
                                @elseif(strtolower($acc->provider ?? '') === 'udara360')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                        Udara360
                                    </span>
                                @elseif(strtolower($acc->provider ?? '') === 'hopepsb')
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700 border border-amber-200">
                                        Hope PSB
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                        {{ ucfirst($acc->provider ?? 'PalmPay') }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-xs text-gray-500">
                                {{ $acc->created_at ? $acc->created_at->format('M d, Y H:i') : 'N/A' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-10 text-center text-sm text-gray-400">
                                No customer virtual accounts created yet.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($allAccounts->hasPages())
            <div class="px-6 py-3 border-t border-gray-100 bg-gray-50">
                {{ $allAccounts->links() }}
            </div>
        @endif
    </div>

    <x-slot:headerTitle>
        Virtual Accounts
    </x-slot:headerTitle>
</div>

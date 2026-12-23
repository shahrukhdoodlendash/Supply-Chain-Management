<?php

namespace App\Services;

use App\Models\Currency;
use Illuminate\Support\Facades\DB;

class CurrencyService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly ActivityLogger $logger
    ) {}

    public function setDefault(Currency $currency): Currency
    {
        return DB::transaction(function () use ($currency): Currency {
            Currency::query()->where('id', '!=', $currency->id)->update(['is_default' => false]);

            $currency->update([
                'is_default' => true,
                'is_active' => true,
            ]);

            $this->settings->set(
                'default_currency_id',
                $currency->id,
                'localization',
                'integer',
                'Default Currency',
                true
            );

            $this->logger->log(
                'currencies',
                'set_default',
                "Set {$currency->code} as default currency.",
                $currency
            );

            return $currency->refresh();
        });
    }
}

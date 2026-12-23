<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Services\ActivityLogger;
use App\Services\CurrencyService;
use App\Services\SettingService;
use DateTimeZone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SiteSettingController extends Controller
{
    public function index(Request $request, SettingService $settings): View
    {
        abort_unless($request->user()->can('settings.view'), 403);

        $currencies = Currency::query()
            ->active()
            ->orderBy('code')
            ->get()
            ->mapWithKeys(fn (Currency $c) => [$c->id => "{$c->code} — {$c->name} ({$c->symbol})"]);

        $timezones = collect(DateTimeZone::listIdentifiers())->mapWithKeys(fn (string $tz) => [$tz => $tz]);

        $dateFormats = [
            'd M Y' => '22 Dec 2026 (d M Y)',
            'Y-m-d' => '2026-12-22 (Y-m-d)',
            'd/m/Y' => '22/12/2026 (d/m/Y)',
            'm/d/Y' => '12/22/2026 (m/d/Y)',
        ];

        $timeFormats = [
            'H:i' => '24-hour (14:30)',
            'h:i A' => '12-hour (02:30 PM)',
        ];

        return view('settings.site.index', [
            'values' => $settings->all(),
            'currencies' => $currencies,
            'timezones' => $timezones,
            'dateFormats' => $dateFormats,
            'timeFormats' => $timeFormats,
        ]);
    }

    public function update(
        Request $request,
        SettingService $settings,
        CurrencyService $currencyService,
        ActivityLogger $logger
    ): RedirectResponse {
        abort_unless($request->user()->can('settings.edit'), 403);

        $validated = $request->validate([
            'organization_name' => ['required', 'string', 'max:150'],
            'organization_logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp,svg', 'max:2048'],
            'organization_address' => ['nullable', 'string', 'max:1000'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'email_address' => ['nullable', 'email', 'max:150'],
            'default_currency_id' => ['nullable', Rule::exists('currencies', 'id')->where('is_active', true)->whereNull('deleted_at')],
            'timezone' => ['required', 'string', 'timezone:all'],
            'date_format' => ['required', 'string', Rule::in(['d M Y', 'Y-m-d', 'd/m/Y', 'm/d/Y'])],
            'time_format' => ['required', 'string', Rule::in(['H:i', 'h:i A'])],
            'system_name' => ['required', 'string', 'max:120'],
            'system_description' => ['nullable', 'string', 'max:500'],
        ]);

        if ($request->hasFile('organization_logo')) {
            $oldLogo = $settings->get('organization_logo');
            if ($oldLogo) {
                Storage::disk('public')->delete($oldLogo);
            }
            $logoPath = $request->file('organization_logo')->store('branding', 'public');
            $settings->set('organization_logo', $logoPath, 'organization', 'file', 'Organization Logo', true);
        }

        $settings->setMany([
            'organization_name' => $validated['organization_name'],
            'organization_address' => $validated['organization_address'] ?? null,
            'contact_number' => $validated['contact_number'] ?? null,
            'email_address' => $validated['email_address'] ?? null,
        ], 'organization');

        $settings->setMany([
            'timezone' => $validated['timezone'],
            'date_format' => $validated['date_format'],
            'time_format' => $validated['time_format'],
        ], 'localization');

        $settings->setMany([
            'system_name' => $validated['system_name'],
            'system_description' => $validated['system_description'] ?? null,
        ], 'system');

        if (! empty($validated['default_currency_id'])) {
            $currency = Currency::query()->find($validated['default_currency_id']);
            if ($currency) {
                $currencyService->setDefault($currency);
            }
        }

        $logger->log('settings', 'update', 'Updated site settings.');

        return redirect()->route('settings.index')->with('success', 'Site settings saved successfully.');
    }
}

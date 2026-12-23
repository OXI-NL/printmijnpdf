<?php

namespace App\Http\Controllers;

use App\Models\AccountingSetting;
use App\Models\ExactTrialImport;
use App\Models\FinancialReportEvent;
use App\Services\Accounting\Money;
use App\Services\Accounting\Period;
use App\Services\Accounting\Xml\ExactXml;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Boekhoudinstellingen: alleen voor het eigenaar-account (OwnerAuth). Opslaan maakt altijd een nieuwe versie. */
class AdminAccountingSettingsController extends Controller
{
    public const SETTLEMENTS = [
        'journal' => 'Het verkoopboek boekt zelf op de Mollie-rekening (tegenrekening van het dagboek)',
        'debtor' => 'Via een openstaande post op de verzameldebiteur, die ik daarna in Exact afletter',
        'separate' => 'Ik boek het totaal daarna zelf over naar de Mollie-rekening',
    ];

    public function edit()
    {
        $settings = $this->current();

        return view('admin.accounting-settings', [
            'settings' => $settings,
            'formats' => ExactXml::formats(),
            'settlements' => self::SETTLEMENTS,
            'effectiveFrom' => Period::previous()->start()->toDateString(),
            'history' => AccountingSetting::orderByDesc('effective_from')->orderByDesc('id')->get(),
            'trial' => ExactTrialImport::latestFor($settings),
            'trialPossible' => $this->trialObstacle($settings) === null,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $code = ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9 ._\-]*$/'];
        $text = ['nullable', 'string', 'max:150'];
        $input = $request->validate([
            'effective_from' => 'required|date_format:Y-m-d|after_or_equal:2024-01-01|before:2100-01-01',
            'company_name' => 'required|string|max:150',
            'trade_name' => 'required|string|max:150',
            'kvk_number' => ['required', 'regex:/^\d{8}$/'],
            'btw_id' => ['required', 'regex:/^[A-Z]{2}[A-Z0-9]{2,14}$/'],
            'address' => $text, 'postcode' => $text, 'city' => $text,
            'currency' => 'required|in:EUR',
            'exact_product' => $text,
            'journal_type' => $text,
            'exact_administration' => $code, 'journal_code' => $code, 'debtor_code' => $code, 'cost_center' => $code,
            'account_revenue' => $code, 'account_debtors' => $code, 'account_mollie' => $code, 'account_mollie_fees' => $code, 'account_rounding' => $code,
            'mollie_settlement' => ['nullable', Rule::in(array_keys(self::SETTLEMENTS))],
            'xml_format' => ['nullable', Rule::in(array_keys(ExactXml::formats()))],
            'vat_rates' => 'required|array|max:10',
            'vat_rates.*.rate' => ['nullable', 'regex:/^\d{1,2}([.,]\d{1,2})?$/'],
            'vat_rates.*.code' => $code,
            'vat_rates.*.account' => $code,
            'vat_rates.*.vat_account' => $code,
            'xsd' => 'nullable|file|max:2048',
        ], [
            'regex' => 'De waarde bij :attribute klopt niet.',
            'xsd.max' => 'Het XML-schema is groter dan 2 MB.',
        ], ['kvk_number' => 'KvK-nummer', 'btw_id' => 'btw-id', 'vat_rates.*.rate' => 'btw-tarief', 'vat_rates.*.code' => 'btw-code']);

        $rates = [];
        foreach ($input['vat_rates'] as $row) {
            if (trim((string) ($row['rate'] ?? '')) === '') {
                continue;
            }
            $rate = Money::toDecimal(Money::fromDecimal(str_replace(',', '.', $row['rate'])));
            if (isset($rates[$rate])) {
                return redirect()->back()->withInput()->with('error', 'Het tarief '.Money::rateLabel($rate).' staat er twee keer in.');
            }
            $rates[$rate] = ['rate' => $rate, 'code' => trim((string) ($row['code'] ?? '')), 'account' => trim((string) ($row['account'] ?? '')), 'vat_account' => trim((string) ($row['vat_account'] ?? ''))];
        }
        if ($rates === []) {
            return redirect()->back()->withInput()->with('error', 'Vul minstens één btw-tarief in.');
        }

        $current = $this->current();
        $data = array_map(fn ($value) => trim((string) $value), Arr::except($input, ['effective_from', 'vat_rates', 'xsd']));
        $data['vat_rates'] = array_values($rates);
        $data += Arr::only($current, ['xsd_path', 'xsd_hash', 'xsd_name']);

        if ($file = $request->file('xsd')) {
            $xsd = (string) $file->get();
            $errors = ExactXml::inspectSchema($xsd);
            if ($errors !== []) {
                return redirect()->back()->withInput()->with('error', 'Het XML-schema is niet geaccepteerd: '.implode(' ', $errors));
            }
            $data['xsd_hash'] = hash('sha256', $xsd);
            $data['xsd_path'] = config('accounting.xsd_directory')."/{$data['xsd_hash']}.xsd";
            $data['xsd_name'] = mb_substr(basename($file->getClientOriginalName()), 0, 100);
            Storage::disk('local')->put($data['xsd_path'], $xsd);
        }

        AccountingSetting::create(['effective_from' => $input['effective_from'], 'data' => $data, 'created_by' => session('admin_username')]);
        $changed = array_keys(array_filter($data, fn ($value, $key) => ($current[$key] ?? null) !== $value, ARRAY_FILTER_USE_BOTH));
        FinancialReportEvent::log('boekhoudinstellingen opgeslagen', session('admin_username'), null, "Vanaf {$input['effective_from']}. Gewijzigd: ".(implode(', ', $changed) ?: 'niets'));

        return redirect()->route('admin.accounting')->with('success', 'Opgeslagen als nieuwe versie. Definitieve rapportages veranderen hier niet door.');
    }

    /** De eigenaar bevestigt dat het proefbestand goed in Exact is aangekomen. */
    public function confirmTrial(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'omzet' => 'accepted', 'btw' => 'accepted', 'mollie' => 'accepted', 'posten' => 'accepted',
            'note' => 'nullable|string|max:500',
        ], ['accepted' => 'Vink alle vier de controles aan. Klopt er een niet, bevestig de proefimport dan nog niet.']);

        $settings = $this->current();
        if (($obstacle = $this->trialObstacle($settings)) !== null) {
            return redirect()->route('admin.accounting')->with('error', $obstacle);
        }

        ExactTrialImport::create([
            'config_hash' => ExactTrialImport::hashFor($settings),
            'vat_amount_kept' => $request->boolean('vat_amount_kept'),
            'note' => $input['note'] ?? null,
            'confirmed_by' => session('admin_username'),
        ]);
        FinancialReportEvent::log('proefimport bevestigd', session('admin_username'), null, $input['note'] ?? null);

        return redirect()->route('admin.accounting')->with('success', 'De proefimport is bevestigd. Wijzig je hierna iets aan de Exact-instellingen, dan is een nieuwe proefimport nodig.');
    }

    private function trialObstacle(array $settings): ?string
    {
        if (ExactXml::format($settings) === null) {
            return 'Kies eerst een XML-importformaat.';
        }

        return $settings['xsd_path'] === '' ? 'Upload eerst het XML-schema (XSD) van Exact.' : null;
    }

    /** De versie die het laatst ingaat; het formulier werkt daarop verder. */
    private function current(): array
    {
        $latest = AccountingSetting::orderByDesc('id')->first();

        return array_merge(config('accounting.defaults'), $latest?->data ?? []);
    }
}

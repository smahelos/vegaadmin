<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Payment\Services\BankApplicationService;
use App\Application\Shared\Geography\Presenters\CountryOptionsPresenter;
use App\Application\Shared\Money\Presenters\CurrencyOptionsPresenter;
use App\Application\Shared\Translation\Presenters\LanguageOptionsPresenter;
use App\Domain\Shared\Geography\Enums\Country;
use Illuminate\Support\Facades\App;

/**
 * Options of the country, bank, language and currency selects of party and bank account forms.
 */
trait ProvidesPartyOptions
{
    private CountryOptionsPresenter $countries;

    private BankApplicationService $banks;

    private LanguageOptionsPresenter $languages;

    private CurrencyOptionsPresenter $currencies;

    /** Livewire calls it through the container before every request of the component. */
    public function bootProvidesPartyOptions(
        CountryOptionsPresenter $countries,
        BankApplicationService $banks,
        LanguageOptionsPresenter $languages,
        CurrencyOptionsPresenter $currencies,
    ): void {
        $this->countries = $countries;
        $this->banks = $banks;
        $this->languages = $languages;
        $this->currencies = $currencies;
    }

    /**
     * @return array<string, string> country name by code
     */
    protected function countryOptions(): array
    {
        return $this->countries->options(App::getLocale());
    }

    /**
     * Active banks of the account's country; empty for a country without a bank list, where the code is typed.
     *
     * @return array<string, string> label by bank code
     */
    protected function bankOptions(string $country): array
    {
        $country = Country::tryFrom($country);
        if ($country === null) {
            return [];
        }

        $options = [];
        foreach ($this->banks->listActive($country) as $bank) {
            if ($bank->code !== null) {
                $options[$bank->code] = $bank->code . ' – ' . $bank->name;
            }
        }

        return $options;
    }

    /**
     * @return array<string, string> language name by code
     */
    protected function languageOptions(): array
    {
        return $this->languages->options(App::getLocale());
    }

    /**
     * @return array<string, string> label by currency code
     */
    protected function currencyOptions(): array
    {
        return $this->currencies->options(App::getLocale());
    }
}

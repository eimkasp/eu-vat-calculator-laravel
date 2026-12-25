<?php

namespace App\Livewire;

use App\Models\Country;
use App\Support\Vat\StandardRateHistory;
use App\Traits\TracksCountryViews;
use Livewire\Attributes\Locked;
use Livewire\Component;

class VatCalculator extends Component
{
    use TracksCountryViews;

    #[Locked]
    public ?string $slug = null;

    /** @var array{amount: ?string, rate: ?string, mode: ?string, date: ?string} */
    #[Locked]
    public array $prefill = ['amount' => null, 'rate' => null, 'mode' => null, 'date' => null];

    /** The country mount() found, so the first render does not look it up again. */
    private ?Country $country = null;

    public function mount(?string $slug = null): void
    {
        $this->prefill = [
            'amount' => is_string($amount = request()->query('amount')) && is_numeric($amount) ? $amount : null,
            'rate' => is_string($rate = request()->query('rate')) && is_numeric($rate) ? $rate : null,
            'mode' => in_array($mode = request()->query('mode'), ['include', 'exclude'], true) ? $mode : null,
            'date' => StandardRateHistory::parseDate(request()->query('date'))?->toDateString(),
        ];

        if ($slug === null) {
            return;
        }

        $this->country = $this->findCountry($slug);

        abort_unless($this->country, 404);

        $this->slug = $this->country->slug;
        $this->trackCountryView($this->country, 'calculator-view');
    }

    public function render()
    {
        $country = $this->country ?? ($this->slug ? $this->findCountry($this->slug) : null);

        return view('livewire.vat-calculator', [
            'country' => $country,
            'isCountryPage' => $country !== null,
        ]);
    }

    private function findCountry(string $slug): ?Country
    {
        return Country::calculatorAvailable()->where('slug', $slug)->first();
    }
}

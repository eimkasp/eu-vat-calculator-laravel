<?php

namespace App\Livewire;

use App\Models\Country;
use App\Support\Vat\AmountParser;
use App\Support\Vat\CrossBorderVat;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Which country's VAT applies to a sale, decided by App\Support\Vat\CrossBorderVat. */
class CrossBorderSale extends Component
{
    private const DEFAULT_SELLER = 'germany';

    private const DEFAULT_CUSTOMER = 'france';

    /** Slug of the seller's member state, or CrossBorderVat::OUTSIDE. */
    #[Url(except: self::DEFAULT_SELLER)]
    public string $from = self::DEFAULT_SELLER;

    #[Url(except: self::DEFAULT_CUSTOMER)]
    public string $to = self::DEFAULT_CUSTOMER;

    #[Url(except: 'consumer')]
    public string $customer = 'consumer';

    #[Url(except: 'goods')]
    public string $sale = 'goods';

    /** Sales to consumers in other EU countries: "under" or "over" the yearly limit. */
    #[Url(except: 'under')]
    public string $limit = 'under';

    #[Url(except: '100')]
    public string $amount = '100';

    public function mount(): void
    {
        $this->sanitize();
    }

    public function updated(): void
    {
        $this->sanitize();
    }

    public function choose(string $customer, string $sale): void
    {
        $this->customer = $customer;
        $this->sale = $sale;
        $this->sanitize();
    }

    /**
     * The member states by slug, in the order of their names in the current language.
     *
     * @return Collection<string, Country>
     */
    #[Computed]
    public function countries(): Collection
    {
        $collator = new \Collator(app()->getLocale());

        return Country::query()
            ->where('is_eu_member', true)
            ->get()
            ->sort(fn (Country $a, Country $b) => $collator->compare($a->display_name, $b->display_name))
            ->keyBy('slug');
    }

    public function answer(?string $customer = null, ?string $sale = null): CrossBorderVat
    {
        return CrossBorderVat::decide(
            $this->countries->get($this->from),
            $this->countries->get($this->to),
            ($customer ?? $this->customer) === 'business',
            $sale ?? $this->sale,
            $this->limit === 'over',
        );
    }

    public function render()
    {
        $answer = $this->answer();
        $net = AmountParser::parse($this->amount, app()->getLocale());

        return view('livewire.cross-border-sale', [
            'answer' => $answer,
            'calculation' => $net !== null && $net > 0 ? $answer->calculation($net) : null,
            'amountInvalid' => trim($this->amount) !== '' && ($net === null || $net < 0),
        ]);
    }

    /** The option for a country written as a slug, code or name; null when it names none. */
    private function place(string $value): ?string
    {
        if ($value === CrossBorderVat::OUTSIDE || $this->countries->has($value)) {
            return $value;
        }

        $country = CrossBorderVat::findCountry($value);

        return $country === false ? null : ($country?->is_eu_member ? $country->slug : CrossBorderVat::OUTSIDE);
    }

    /** Values from the address or the browser that the form does not offer fall back to the defaults. */
    private function sanitize(): void
    {
        $this->from = $this->place($this->from) ?? self::DEFAULT_SELLER;
        $this->to = $this->place($this->to) ?? self::DEFAULT_CUSTOMER;
        $this->customer = $this->customer === 'business' ? 'business' : 'consumer';
        $this->sale = in_array($this->sale, CrossBorderVat::SUPPLIES, true) ? $this->sale : 'goods';
        $this->limit = $this->limit === 'over' ? 'over' : 'under';
        $this->amount = mb_substr($this->amount, 0, 20);
    }
}

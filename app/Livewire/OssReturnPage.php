<?php

namespace App\Livewire;

use App\Models\Country;
use App\Support\Vat\OssReturn;
use Carbon\CarbonImmutable;
use Livewire\Component;

/** The figures of a One Stop Shop return, worked out in the browser: the sales are never sent to the server. */
class OssReturnPage extends Component
{
    public function render()
    {
        $day = fn (string $date) => Country::formatDate(CarbonImmutable::parse($date));

        return view('livewire.oss-return-page', [
            'countries' => OssReturn::countries(),
            'quarters' => collect(OssReturn::quarters())->map(fn (array $quarter) => $quarter + [
                'label' => substr($quarter['id'], 5).' '.substr($quarter['id'], 0, 4),
                'period' => $day($quarter['from']).' – '.$day($quarter['to']),
                'last_day' => $day($quarter['to']),
                'due_day' => $day($quarter['due']),
            ])->all(),
        ]);
    }
}

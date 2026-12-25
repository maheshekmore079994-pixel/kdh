<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Age-as-on, days-between and date-shift calculator for form filling. Browser-side maths, nothing stored. */
#[Title('Age & date calculator')]
class DateCalculator extends Component
{
    public function render(): View
    {
        return view('livewire.tools.date-calculator');
    }
}

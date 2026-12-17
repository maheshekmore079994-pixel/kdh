<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Operator Tools')]
class Index extends Component
{
    public function render(): View
    {
        return view('livewire.tools.index');
    }
}

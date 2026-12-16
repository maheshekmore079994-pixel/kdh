<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Photo Print Studio')]
class PhotoStudio extends Component
{
    public function render(): View
    {
        return view('livewire.tools.photo-studio');
    }
}

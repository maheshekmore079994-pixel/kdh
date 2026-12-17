<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Document / ID Card Studio')]
class DocumentStudio extends Component
{
    public function render(): View
    {
        return view('livewire.tools.document-studio');
    }
}

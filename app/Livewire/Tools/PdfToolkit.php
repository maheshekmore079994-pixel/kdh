<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.tool')]
#[Title('PDF Toolkit')]
class PdfToolkit extends Component
{
    public function render(): View
    {
        return view('livewire.tools.pdf-toolkit');
    }
}

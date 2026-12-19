<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.tool')]
#[Title('Image Toolkit')]
class ImageToolkit extends Component
{
    public function render(): View
    {
        return view('livewire.tools.image-toolkit');
    }
}

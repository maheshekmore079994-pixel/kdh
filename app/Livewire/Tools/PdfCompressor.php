<?php

namespace App\Livewire\Tools;

use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Shrinks a PDF under a portal's upload limit entirely in the browser (pdf.js render → JPEG → pdf-lib).
 * Nothing is uploaded; the component only serves the page.
 */
#[Layout('layouts.tool')]
#[Title('PDF Compressor')]
class PdfCompressor extends Component
{
    public function render(): View
    {
        return view('livewire.tools.pdf-compressor');
    }
}

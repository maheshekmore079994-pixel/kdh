<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class HelpersTest extends TestCase
{
    public function test_whatsapp_link_accepts_indian_mobiles_only(): void
    {
        $this->assertSame('https://wa.me/919876543210', whatsapp_link('98765 43210'));
        $this->assertSame('https://wa.me/919876543210', whatsapp_link('+91 9876543210'));
        $this->assertSame('https://wa.me/919876543210?text=Namaste%20%26%20hi', whatsapp_link('9876543210', 'Namaste & hi'));
        $this->assertNull(whatsapp_link('12345'));
        $this->assertNull(whatsapp_link('5876543210'));
        $this->assertNull(whatsapp_link(null));
    }

    public function test_tel_link_normalises_country_code(): void
    {
        $this->assertSame('tel:+919876543210', tel_link('919876543210'));
        $this->assertSame('tel:+919876543210', tel_link('98765-43210'));
        $this->assertNull(tel_link(''));
    }
}

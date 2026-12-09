<?php

namespace Tests\Unit;

use App\Support\AmountInWords;
use PHPUnit\Framework\TestCase;

class AmountInWordsTest extends TestCase
{
    public function test_sums_read_as_on_a_payment_voucher(): void
    {
        $this->assertSame('ONE HUNDRED AND SIX THOUSAND FOUR HUNDRED AND TWENTY FIVE NAIRA ONLY', AmountInWords::naira(106425));
        $this->assertSame('ONE MILLION ONE HUNDRED AND FIFTY THOUSAND NAIRA ONLY', AmountInWords::naira(1150000));
        $this->assertSame('ONE THOUSAND AND FIVE NAIRA ONLY', AmountInWords::naira(1005));
        $this->assertSame('TWO THOUSAND NAIRA, FIFTY KOBO ONLY', AmountInWords::naira('2000.50'));
        $this->assertSame('SEVENTY KOBO ONLY', AmountInWords::naira(0.7));
        $this->assertSame('ZERO NAIRA ONLY', AmountInWords::naira(0));
        $this->assertSame('three billion and one', AmountInWords::words(3_000_000_001));
        $this->assertSame('nineteen million two hundred thousand and ninety', AmountInWords::words(19_200_090));
    }
}

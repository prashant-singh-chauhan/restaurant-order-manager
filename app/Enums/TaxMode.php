<?php

namespace App\Enums;

/**
 * How a restaurant is taxed (spec §3.1). `Gst` splits into CGST/SGST; `None`
 * charges no tax.
 */
enum TaxMode: string
{
    case Gst = 'gst';
    case None = 'none';
}

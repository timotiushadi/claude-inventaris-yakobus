<?php

namespace App\Enums;

/**
 * Jenis foto pekerjaan vendor (ADR-0013 butir 14-19, checkpoint 6.8a, Q-6.8-2): sebelum atau sesudah pengerjaan.
 */
enum VendorWorkPhotoKind: string
{
    case Before = 'before';
    case After = 'after';
}

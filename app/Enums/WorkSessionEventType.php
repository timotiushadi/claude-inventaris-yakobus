<?php

namespace App\Enums;

/**
 * Jenis event jejak Sesi Kerja Vendor (ADR-0013 butir 15), tersimpan di `work_session_events.type`.
 * `SignedIn` ditulis 6.7b (penukaran token di Portal); 6.7a hanya menyediakannya sebagai nilai sah.
 */
enum WorkSessionEventType: string
{
    case Opened = 'opened';
    case LinkReissued = 'link_reissued';
    case SignedIn = 'signed_in';
    case Closed = 'closed';
}

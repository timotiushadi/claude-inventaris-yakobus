import { useTranslation } from '@/lib/translations';
import type { PortalFailure } from './portal-http';

/**
 * Teks alasan dan galat isian Portal Vendor (checkpoint 6.8c, DA-6.8c-3, M-4). Teks dari server TIDAK pernah
 * dipakai: klien memetakan `reason` dan kode galat ke `lang/id/portal.php`.
 *
 * Tiap alasan punya cabang pemanggilan literal ke kunci `reason.<alasan>` dan penerjemahnya WAJIB bernama `t`:
 * penjaga H8 (PHP) hanya memindai pemanggilan t dengan kunci literal, jadi kunci yang dirakit (template string)
 * lolos tanpa diperiksa. Daftar alasan di sini dijaga paritas dengan server oleh `portal-static.test.ts`.
 */
export type MessageParams = {
    count?: number;
    max?: number;
};

export function useReasonText() {
    const t = useTranslation();

    return (reason: string, params: MessageParams = {}): string => {
        switch (reason) {
            case 'not_in_po':
                return t('reason.not_in_po');
            case 'session_ended':
                return t('reason.session_ended');
            case 'invalid':
                return t('reason.invalid');
            case 'concurrency_retry':
                return t('reason.concurrency_retry');
            case 'not_acceptable':
                return t('reason.not_acceptable');
            case 'server_error':
                return t('reason.server_error');
            case 'not_found':
                return t('reason.not_found');
            case 'method_not_allowed':
                return t('reason.method_not_allowed');
            case 'photo_too_large':
                return t('reason.photo_too_large');
            case 'csrf_mismatch':
                return t('reason.csrf_mismatch');
            case 'rate_limited':
                return t('reason.rate_limited');
            case 'unavailable':
                return t('reason.unavailable');
            case 'already_started':
                return t('reason.already_started');
            case 'already_finished':
                return t('reason.already_finished');
            case 'not_started':
                return t('reason.not_started');
            case 'photos_incomplete':
                // Tanpa nilai bawaan: pemanggil WAJIB mengirim `count` dari server; bila lupa, placeholder tampak di layar.
                return t(
                    'reason.photos_incomplete',
                    params.count === undefined ? {} : { count: params.count },
                );
            case 'photo_limit':
                return t(
                    'reason.photo_limit',
                    params.max === undefined ? {} : { max: params.max },
                );
            case 'work_in_progress':
                return t('reason.work_in_progress');
            case 'nothing_to_submit':
                return t('reason.nothing_to_submit');
            case 'po_changed':
                return t('reason.po_changed');
            case 'not_worked_in_session':
                return t('reason.not_worked_in_session');
            case 'proposal_pending':
                return t('reason.proposal_pending');
            case 'proposal_limit':
                return t('reason.proposal_limit');
            case 'status_changed':
                return t('reason.status_changed');
            default:
                return t('client_error.unknown');
        }
    };
}

export function useFieldErrorText() {
    const t = useTranslation();

    return (code: string): string => {
        switch (code) {
            case 'required':
                return t('field_error.required');
            case 'invalid':
                return t('field_error.invalid');
            case 'invalid_type':
                return t('field_error.invalid_type');
            case 'too_long':
                return t('field_error.too_long');
            case 'photo_too_large':
                return t('field_error.photo_too_large');
            case 'photo_type':
                return t('field_error.photo_type');
            case 'photo_heic':
                return t('field_error.photo_heic');
            case 'photo_pixels':
                return t('field_error.photo_pixels');
            default:
                return t('field_error.invalid');
        }
    };
}

/** Kode galat pertama untuk sebuah isian, atau null. */
export function firstFieldError(
    failure: PortalFailure | null,
    field: string,
): string | null {
    if (failure === null || failure.ok || failure.kind !== 'reason') {
        return null;
    }

    return failure.errors?.[field]?.[0] ?? null;
}

/** Teks galat umum satu kegagalan (`ended` dan `aborted` ditangani pemanggilnya). */
export function useFailureText() {
    const t = useTranslation();
    const reasonText = useReasonText();

    return (failure: PortalFailure, params: MessageParams = {}): string => {
        if (failure.ok) {
            return '';
        }

        if (failure.kind === 'reason') {
            return reasonText(failure.reason, params);
        }

        if (failure.kind === 'network') {
            return t('client_error.network');
        }

        return t('client_error.unknown');
    };
}

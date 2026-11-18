import { describe, expect, it } from 'vitest';
import { initialTab } from './initial-tab';

const TABS = ['assets', 'work_sessions', 'status_proposals', 'documents'];

describe('initialTab (FT1, FT2)', () => {
    it('FT1: ?tab= yang ada di daftar tab server dipakai', () => {
        expect(
            initialTab('/purchase-orders/po1?tab=status_proposals', TABS),
        ).toBe('status_proposals');
    });

    it.each([
        [
            'tab di luar daftar server',
            '/purchase-orders/po1?tab=payments',
            'assets',
        ],
        ['nilai asing', '/purchase-orders/po1?tab=foo', 'assets'],
        ['nilai kosong', '/purchase-orders/po1?tab=', 'assets'],
        ['kunci prototipe', '/purchase-orders/po1?tab=__proto__', 'assets'],
        [
            'parameter lain mendahului',
            '/purchase-orders/po1?page=2&tab=documents',
            'documents',
        ],
        ['tanpa query', '/purchase-orders/po1', 'assets'],
        ['dengan fragmen', '/purchase-orders/po1?tab=documents#x', 'documents'],
    ])('FT2: %s', (_label, url, expected) => {
        expect(initialTab(url, TABS)).toBe(expected);
    });

    it('FT2: daftar tab kosong jatuh ke assets', () => {
        expect(initialTab('/purchase-orders/po1?tab=documents', [])).toBe(
            'assets',
        );
    });
});

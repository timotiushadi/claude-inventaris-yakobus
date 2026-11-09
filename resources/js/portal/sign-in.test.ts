import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

const TOKEN = 'SY.abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUV';

/**
 * V1-V3 (checkpoint 6.7b; ADR-0013 butir 8): halaman masuk statis membaca fragmen, membuangnya dari alamat dan riwayat SEBELUM
 * mengirim, mengirim token lewat POST, lalu mengosongkan input; fragmen kosong = kembali ke /portal.
 */
describe('sign-in.ts', () => {
    let submitted: { token: FormDataEntryValue | null; hash: string }[];

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    beforeEach(() => {
        vi.resetModules();
        submitted = [];
        document.body.innerHTML =
            '<form id="portal-sign-in-form" method="post" action="/portal/masuk"><input type="hidden" name="token" value=""></form>';
        vi.spyOn(HTMLFormElement.prototype, 'submit').mockImplementation(
            function (this: HTMLFormElement) {
                submitted.push({
                    token: new FormData(this).get('token'),
                    hash: window.location.hash,
                });
            },
        );
    });

    it('V1: token terkirim utuh, lalu alamat bersih, history.state null, input kosong', async () => {
        window.history.replaceState(null, '', `/portal/masuk#${TOKEN}`);
        expect(window.location.hash).toBe(`#${TOKEN}`);

        await import('./sign-in');

        expect(submitted).toEqual([{ token: TOKEN, hash: '' }]);
        expect(window.location.hash).toBe('');
        expect(window.location.pathname).toBe('/portal/masuk');
        expect(window.location.search).toBe('');
        expect(window.history.state).toBeNull();
        expect(
            (document.querySelector('input[name=token]') as HTMLInputElement)
                .value,
        ).toBe('');
    });

    it('V2: fragmen kosong tidak mengirim apa pun', async () => {
        const replace = vi.fn();
        vi.stubGlobal('location', {
            hash: '',
            pathname: '/portal/masuk',
            search: '',
            replace,
        });
        window.history.replaceState(null, '', '/portal/masuk');

        await import('./sign-in');

        expect(submitted).toEqual([]);
        expect(replace).toHaveBeenCalledWith('/portal');
    });

    it('V3: query ikut dibuang bersama fragmen', async () => {
        window.history.replaceState(null, '', `/portal/masuk?a=b#${TOKEN}`);

        await import('./sign-in');

        expect(window.location.search).toBe('');
        expect(window.location.hash).toBe('');
        expect(submitted).toEqual([{ token: TOKEN, hash: '' }]);
    });
});

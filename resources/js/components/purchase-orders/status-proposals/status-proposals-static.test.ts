import { readdirSync, readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

/**
 * Penjaga statis tab Usulan Status (checkpoint 6.9c, SX1 dan SX2): klien tidak menghitung, mengurutkan, merakit URL foto,
 * atau menyimpan apa pun; semua teks statis ada di `lang/id/ui.php`. Pola `po-work-sessions-panel.test.tsx`: pemindai
 * diuji dulu terhadap fixture (kontrol positif).
 */
const DIR = 'resources/js/components/purchase-orders/status-proposals';

const stripComments = (source: string): string =>
    source.replace(/\/\*[\s\S]*?\*\//g, '').replace(/^\s*\/\/.*$/gm, '');

const files = readdirSync(DIR)
    .filter((name) => /\.(ts|tsx)$/.test(name) && !/\.test\./.test(name))
    .map((name) => ({
        name,
        code: stripComments(readFileSync(`${DIR}/${name}`, 'utf8')),
    }));

/** `useForm` DIIZINKAN (dialog keputusan memakai Inertia); selain itu sama dengan panel sesi kerja. */
const FORBIDDEN: [string, RegExp][] = [
    ['dangerouslySetInnerHTML', /dangerouslySetInnerHTML/],
    ['menghitung tanggal', /new Date|Date\.now|\bDate\(/],
    ['penyimpanan peramban', /localStorage|sessionStorage/],
    ['fetch langsung', /\bfetch\(/],
    ['useHttp', /useHttp/],
    ['tulis lewat router', /router\.(post|put|patch|delete)/],
    ['cabang ponsel/desktop', /useIsMobileShell/],
    ['URL foto dirakit klien', /vendor-photos/],
    ['mengurutkan di klien', /\.sort\(/],
    ['atribut tur', /data-tour/],
];

describe('SX1: penjaga statis berkas tab Usulan Status', () => {
    it('memindai ketiga berkas komponen (kontrol positif jumlah)', () => {
        expect(files.map((file) => file.name).sort()).toEqual([
            'po-status-proposals-panel.tsx',
            'status-proposal-decision-dialog.tsx',
            'status-proposal-row.tsx',
        ]);
    });

    it('fixture berisi setiap pola terlarang dan tiap pola menandainya (kontrol positif pemindai)', () => {
        const fixture = [
            '<div dangerouslySetInnerHTML={{ __html: x }} />',
            'const d = new Date();',
            'localStorage.setItem("a", "b");',
            'void fetch("/x");',
            'const h = useHttp();',
            'router.post("/x");',
            'const m = useIsMobileShell();',
            'const u = `/purchase-orders/${id}/vendor-photos/${p}`;',
            'rows.sort((a, b) => 0);',
            '<div data-tour="x.y" />',
        ].join('\n');

        for (const [name, pattern] of FORBIDDEN) {
            expect(fixture, name).toMatch(pattern);
        }

        expect(FORBIDDEN).toHaveLength(10);
    });

    it.each(FORBIDDEN)('tidak ada %s', (_, pattern) => {
        for (const file of files) {
            expect(file.code, file.name).not.toMatch(pattern);
        }
    });
});

describe('SX2: kunci teks statis ada di lang/id/ui.php', () => {
    it('semua kunci literal dan kunci dinamis yang didaftar eksplisit ada', () => {
        const lang = readFileSync('lang/id/ui.php', 'utf8');
        const used = new Set<string>();
        for (const file of files) {
            for (const match of file.code.matchAll(
                /['"`](status_proposal\.[a-z_.]*)['"`]/g,
            )) {
                used.add(match[1]);
            }
        }

        // Kunci di berkas lain yang dibawa checkpoint ini harus benar-benar dipakai di sumbernya.
        const show = stripComments(
            readFileSync('resources/js/pages/purchase-orders/show.tsx', 'utf8'),
        );
        const cancel = stripComments(
            readFileSync(
                'resources/js/components/purchase-orders/po-cancel-dialog.tsx',
                'utf8',
            ),
        );
        expect(show).toContain("'purchase_order.detail.tab_with_count'");
        expect(cancel).toContain("'purchase_order.cancel.proposals_note'");
        used.add('purchase_order.detail.tab_with_count');
        used.add('purchase_order.cancel.proposals_note');

        // Kunci dinamis (`decision.${decision}`, `auto_rejected.${kode}`, `photos_${kind}`, `photo_${kind}`).
        for (const decision of ['disetujui', 'ditolak']) {
            used.add(`status_proposal.decision.${decision}`);
        }

        for (const code of ['po_dibatalkan', 'po_ditutup']) {
            used.add(`status_proposal.auto_rejected.${code}`);
        }

        for (const kind of ['before', 'after']) {
            used.add(`status_proposal.row.photos_${kind}`);
            used.add(`status_proposal.row.photo_${kind}`);
        }

        expect(used.size).toBeGreaterThan(30);

        for (const key of used) {
            let from = 0;

            for (const segment of key.split('.')) {
                const at = lang.indexOf(`'${segment}' =>`, from);
                expect(at, key).toBeGreaterThanOrEqual(from);
                from = at;
            }
        }
    });
});

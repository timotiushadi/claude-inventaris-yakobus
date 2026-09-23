import type { PropsWithChildren } from 'react';

/**
 * Shell khusus SCR-A01 Login. Frame Figma-nya (file `imqvNls3MUlzaPLksTmrua`,
 * node `35:17`, 420×423) memuat lockup merek di dalam kartu itu sendiri,
 * bukan logo besar + judul terpisah seperti `auth-simple-layout` lama — jadi
 * tidak memakai layout itu. Mengikuti pola kotak-di-tengah yang sama dengan
 * `tenant-select-layout.tsx`: lebar dikunci persis lebar frame Figma.
 */
export default function LoginLayout({ children }: PropsWithChildren) {
    return (
        <div className="bg-surface flex min-h-svh items-center justify-center p-6">
            <div className="border-divider bg-background flex w-full max-w-[420px] flex-col gap-5 border px-6 py-10">
                {children}
            </div>
        </div>
    );
}

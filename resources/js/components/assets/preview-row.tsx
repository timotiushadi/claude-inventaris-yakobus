/**
 * Satu baris "label ... nilai" pada pratinjau akibat di dialog Ubah Status
 * (aset dan komponen). Dipakai bersama supaya tampilannya satu.
 */
export function PreviewRow({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-center justify-between gap-4 text-[13px]">
            <dt className="text-foreground">{label}</dt>
            <dd className="text-foreground font-bold">{value}</dd>
        </div>
    );
}

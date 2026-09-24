import { Head } from '@inertiajs/react';
import { TaskList } from '@/components/tasks/task-list';
import { WarningBanner } from '@/components/dashboard/warning-banner';
import { useTranslation } from '@/lib/translations';
import { index as tasksIndex } from '@/routes/tasks';
import type { TaskData } from '@/types/task';

type Props = {
    task: TaskData;
};

/**
 * SCR-B02 — Tugas Saya (FR-05, FR-13, FR-15, FR-16; BR-122, checkpoint
 * 2.12). Dirender bagi Admin, Inventaris, Sarpras, Auditor saja -- rute
 * `tasks.index` sendiri sudah digate `can:task.view` (Bendahara/
 * Sekretariat/Romo berakhir di SCR-A06 sebelum sampai ke halaman ini,
 * Blueprint AC-09).
 *
 * Daftar penuh, bukan ringkasan -- susunan kategori dan urutannya diputuskan
 * sepenuhnya di server ({@see \App\Support\Task\TaskComposer}); halaman ini
 * hanya merender apa yang dikirim (ST-P1: empty positif "tidak ada
 * pekerjaan tergantung").
 */
export default function Tasks({ task: data }: Props) {
    const t = useTranslation();

    return (
        <>
            <Head title={t('tasks.title')} />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {data.usingFixtureData && (
                    <WarningBanner>{t('tasks.fixture_notice')}</WarningBanner>
                )}

                <p className="text-h5 text-foreground font-extrabold">
                    {t('tasks.title')}
                </p>

                <TaskList items={data.items} />
            </div>
        </>
    );
}

Tasks.layout = {
    breadcrumbs: [
        {
            title: 'Tugas Saya',
            href: tasksIndex(),
        },
    ],
};

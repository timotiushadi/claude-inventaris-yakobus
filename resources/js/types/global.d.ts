import type { Auth } from '@/types/auth';
import type { Help, Shell, Translations } from '@/types/ui';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            sidebarOpen: boolean;
            shell?: Shell;
            help?: Help;
            locale: string;
            translations: Translations;
            [key: string]: unknown;
        };
    }
}

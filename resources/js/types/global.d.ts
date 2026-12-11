import type { Directive } from 'vue';
import type { Auth } from '@/types/auth';
import type { FlashMessages } from '@/types/ui';

export type NotificationPreview = {
    id: string;
    category: string;
    severity: string;
    title: string;
    message: string;
    farm_name: string | null;
    action_url: string;
    is_read: boolean;
    created_at_human: string;
};

// Extend ImportMeta interface for Vite...
declare module 'vite/client' {
    interface ImportMetaEnv {
        readonly VITE_APP_NAME: string;
        [key: string]: string | boolean | undefined;
    }

    interface ImportMeta {
        readonly env: ImportMetaEnv;
        readonly glob: <T>(pattern: string) => Record<string, () => Promise<T>>;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            activeFarmId: number | null;
            notifications?: {
                unread_count: number;
                recent: NotificationPreview[];
            };
            currency: {
                code: string;
                symbol: string;
            };
            flash: FlashMessages;
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}

declare module 'vue' {
    interface GlobalDirectives {
        vFocus: Directive<HTMLElement, boolean | undefined>;
    }

    interface ComponentCustomProperties {
        $inertia: typeof Router;
        $page: Page;
        $headManager: ReturnType<typeof createHeadManager>;
    }
}

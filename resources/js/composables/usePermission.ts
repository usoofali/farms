import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

export function usePermission() {
    const page = usePage();

    const permissions = computed<string[]>(
        () => page.props.auth?.permissions ?? [],
    );
    const roles = computed<string[]>(() => page.props.auth?.roles ?? []);

    function can(permission: string): boolean {
        return permissions.value.includes(permission);
    }

    function canAny(required: string[]): boolean {
        return required.some((permission) =>
            permissions.value.includes(permission),
        );
    }

    function canAll(required: string[]): boolean {
        return required.every((permission) =>
            permissions.value.includes(permission),
        );
    }

    function hasRole(role: string): boolean {
        return roles.value.includes(role);
    }

    return {
        permissions,
        roles,
        can,
        canAny,
        canAll,
        hasRole,
    };
}

import { usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import BookkeeperLayout from '@/layouts/bookkeeper-layout';
import CustomerLayout from '@/layouts/customer-layout';
import DesignSpecialistLayout from '@/layouts/design-specialist-layout';
import OwnerLayout from '@/layouts/owner-layout';
import ProjectManagerLayout from '@/layouts/project-manager-layout';
import TechnicalAdminLayout from '@/layouts/technical-admin-layout';

/** The signed-in user's own layout, for pages every role has (My Profile, Notifications). */
export default function RoleLayout({ children }: { children: ReactNode }) {
    const role = usePage<{ auth?: { role?: string | null } }>().props.auth?.role;
    const layouts: Record<string, (props: { children: ReactNode }) => ReactNode> = {
        customer: CustomerLayout,
        project_manager: ProjectManagerLayout,
        design_specialist: DesignSpecialistLayout,
        bookkeeper: BookkeeperLayout,
        owner: OwnerLayout,
        technical_admin: TechnicalAdminLayout,
    };
    const Layout = layouts[role ?? ''] ?? CustomerLayout;

    return <Layout>{children}</Layout>;
}

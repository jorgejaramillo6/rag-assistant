import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { type BreadcrumbItem as BreadcrumbItemType, type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';

export function AppSidebarHeader({ breadcrumbs = [] }: { breadcrumbs?: BreadcrumbItemType[] }) {
    const { auth } = usePage<SharedData>().props;

    return (
        <header className="bg-card flex h-14 shrink-0 items-center gap-2 border-b px-4 transition-[width,height] ease-linear">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>

            {/* Perfil del usuario: deja claro "con qué permisos estoy viendo esto" */}
            <div className="text-muted-foreground ml-auto flex items-center gap-2 text-xs">
                <ShieldCheck className="text-primary size-4" />
                <span>
                    Perfil: <span className="text-foreground font-medium">{auth.profile ?? 'Sin perfil asignado'}</span>
                </span>
            </div>
        </header>
    );
}

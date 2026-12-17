import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/react';

/** Un grupo del menú lateral ("Principal", "Administración"…). */
export function NavMain({ items = [], label }: { items: NavItem[]; label: string }) {
    const page = usePage();

    if (items.length === 0) return null;

    return (
        <SidebarGroup className="px-2 py-1">
            <SidebarGroupLabel className="text-sidebar-foreground/50 text-[11px] tracking-wider uppercase">{label}</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => (
                    <SidebarMenuItem key={item.url}>
                        {/* Activo también en sub-rutas: /admin/users/… marca "Usuarios" */}
                        <SidebarMenuButton asChild isActive={page.url === item.url || page.url.startsWith(item.url + '/')} tooltip={item.title}>
                            <Link href={item.url} prefetch>
                                {item.icon && <item.icon />}
                                <span>{item.title}</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                ))}
            </SidebarMenu>
        </SidebarGroup>
    );
}

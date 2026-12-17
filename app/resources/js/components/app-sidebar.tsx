import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type MenuItem, type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { Bot, FileText, FolderTree, Home, ShieldCheck, Users, type LucideIcon } from 'lucide-react';
import AppLogo from './app-logo';

/** Ícono de cada menú (las claves vienen de App\Enums\Menu). */
const ICONS: Record<string, LucideIcon> = {
    documents: FileText,
    chat: Bot,
    'admin.users': Users,
    'admin.profiles': ShieldCheck,
    'admin.resources': FolderTree,
};

const toNavItem = (m: MenuItem): NavItem => ({ title: m.label, url: m.url, icon: ICONS[m.key] });

/**
 * Menú lateral armado con los menús que permite el PERFIL del usuario
 * (llegan del backend en auth.menus). "Inicio" lo ven todos.
 */
export function AppSidebar() {
    const { auth } = usePage<SharedData>().props;

    const principal: NavItem[] = [
        { title: 'Inicio', url: '/dashboard', icon: Home },
        ...auth.menus.filter((m) => m.group === 'Principal').map(toNavItem),
    ];
    const admin = auth.menus.filter((m) => m.group === 'Administración').map(toNavItem);

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="border-sidebar-border border-b py-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-transparent active:bg-transparent">
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="pt-2">
                <NavMain label="Principal" items={principal} />
                <NavMain label="Administración" items={admin} />
            </SidebarContent>

            <SidebarFooter className="border-sidebar-border border-t">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}

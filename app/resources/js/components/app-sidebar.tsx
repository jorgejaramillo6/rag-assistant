import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link } from '@inertiajs/react';
import { FileText, Folder, LayoutGrid, MessageSquare } from 'lucide-react';
import AppLogo from './app-logo';

// Menú principal (parte de arriba del sidebar)
const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        url: '/dashboard',
        icon: LayoutGrid,
    },
    // Página de subida y estado de documentos
    {
        title: 'Documentos',
        url: '/documents',
        icon: FileText,
    },
    // NUEVO: chat RAG con respuestas en streaming
    {
        title: 'Chat',
        url: '/chat',
        icon: MessageSquare,
    },
];

// Links del pie del sidebar
const footerNavItems: NavItem[] = [
    {
        title: 'Repositorio',
        url: 'https://github.com/jorgejaramillo6/rag-assistant',
        icon: Folder,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
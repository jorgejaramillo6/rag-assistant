import { LucideIcon } from 'lucide-react';

/** Un menú que el perfil del usuario permite ver (viene de App\Enums\Menu). */
export interface MenuItem {
    key: string;
    label: string;
    group: 'Principal' | 'Administración';
    url: string;
}

export interface Auth {
    user: User;
    profile: string | null; // nombre del perfil (null = sin perfil asignado)
    menus: MenuItem[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: { success: string | null };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown; // This allows for additional properties...
}

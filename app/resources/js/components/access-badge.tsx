import { cn } from '@/lib/utils';
import { Eye, PencilRuler } from 'lucide-react';

export type Access = 'read' | 'manage';

export const ACCESS_LABEL: Record<Access, string> = { read: 'Lectura', manage: 'Gestión' };

/** "RRHH · Lectura" / "Operaciones · Gestión" con color según el nivel. */
export function AccessBadge({ name, access }: { name: string; access: Access }) {
    const Icon = access === 'manage' ? PencilRuler : Eye;

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded border px-1.5 py-0.5 text-xs whitespace-nowrap',
                access === 'manage' ? 'border-primary/30 bg-primary/10 text-primary' : 'border-border bg-muted text-muted-foreground',
            )}
            title={ACCESS_LABEL[access]}
        >
            <Icon className="size-3" />
            {name}
            <span className="opacity-70">· {ACCESS_LABEL[access]}</span>
        </span>
    );
}

/** Etiqueta neutra (menús, contadores…). */
export function Tag({ children, className }: { children: React.ReactNode; className?: string }) {
    return (
        <span
            className={cn(
                'bg-secondary text-secondary-foreground inline-flex items-center rounded px-1.5 py-0.5 text-xs whitespace-nowrap',
                className,
            )}
        >
            {children}
        </span>
    );
}

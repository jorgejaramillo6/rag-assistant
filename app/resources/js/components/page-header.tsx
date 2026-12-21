import { type ReactNode } from 'react';

/** Encabezado estándar de cada página: título, descripción y acciones a la derecha. */
export function PageHeader({ title, description, actions }: { title: string; description?: string; actions?: ReactNode }) {
    return (
        <div className="flex flex-wrap items-end justify-between gap-4 border-b pb-4">
            <div>
                <h1 className="text-xl font-semibold tracking-tight">{title}</h1>
                {description && <p className="text-muted-foreground mt-1 text-sm">{description}</p>}
            </div>
            {actions && <div className="flex items-center gap-2">{actions}</div>}
        </div>
    );
}

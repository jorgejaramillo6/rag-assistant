import { AccessBadge, type Access } from '@/components/access-badge';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Folder, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';

// ─── Tipos: la forma que arma Admin\ResourceController@index ───────────────
type ResourceRow = {
    id: string;
    name: string;
    description: string | null;
    documents_count: number;
    profiles: { name: string; access: Access }[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Administración', href: '/admin/resources' },
    { title: 'Recursos', href: '/admin/resources' },
];

export default function ResourcesIndex({ resources }: { resources: ResourceRow[] }) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<ResourceRow | 'new' | null>(null);

    function remove(resource: ResourceRow) {
        if (!confirm(`¿Eliminar el recurso ${resource.name}?`)) return;
        router.delete(`/admin/resources/${resource.id}`, { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Recursos" />

            <div className="flex flex-1 flex-col gap-4 p-6">
                <PageHeader
                    title="Recursos"
                    description="Las carpetas de la empresa. Los documentos viven en un recurso; el acceso se da a perfiles (en Perfiles)."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus /> Nuevo recurso
                        </Button>
                    }
                />

                {errors.general && (
                    <p className="border-destructive/30 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm">{errors.general}</p>
                )}

                <div className="bg-card overflow-x-auto rounded-md border">
                    <table className="w-full text-sm">
                        <thead className="bg-muted/60 text-muted-foreground text-left text-xs tracking-wide uppercase">
                            <tr>
                                <th className="px-4 py-3 font-medium">Recurso</th>
                                <th className="px-4 py-3 text-right font-medium">Documentos</th>
                                <th className="px-4 py-3 font-medium">Perfiles con acceso</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {resources.length === 0 && (
                                <tr>
                                    <td colSpan={4} className="text-muted-foreground px-4 py-8 text-center">
                                        Aún no hay recursos. Crea el primero (ej: Recursos Humanos).
                                    </td>
                                </tr>
                            )}
                            {resources.map((r) => (
                                <tr key={r.id} className="hover:bg-muted/30 align-top">
                                    <td className="px-4 py-3">
                                        <p className="flex items-center gap-2 font-medium">
                                            <Folder className="text-primary size-4" /> {r.name}
                                        </p>
                                        {r.description && <p className="text-muted-foreground mt-0.5 pl-6 text-xs">{r.description}</p>}
                                    </td>
                                    <td className="px-4 py-3 text-right tabular-nums">{r.documents_count}</td>
                                    <td className="px-4 py-3">
                                        <div className="flex max-w-md flex-wrap gap-1">
                                            <AccessBadge name="Administrador" access="manage" />
                                            {r.profiles.map((p) => (
                                                <AccessBadge key={p.name} name={p.name} access={p.access} />
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-1">
                                            <Button variant="ghost" size="icon" onClick={() => setEditing(r)} title="Editar">
                                                <Pencil />
                                            </Button>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                onClick={() => remove(r)}
                                                title={r.documents_count > 0 ? 'Tiene documentos: no se puede eliminar' : 'Eliminar'}
                                                disabled={r.documents_count > 0}
                                                className="hover:text-destructive"
                                            >
                                                <Trash2 />
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {editing && <ResourceDialog resource={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

function ResourceDialog({ resource, onClose }: { resource: ResourceRow | null; onClose: () => void }) {
    const form = useForm({
        name: resource?.name ?? '',
        description: resource?.description ?? '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: onClose };
        if (resource) form.put(`/admin/resources/${resource.id}`, options);
        else form.post('/admin/resources', options);
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{resource ? 'Editar recurso' : 'Nuevo recurso'}</DialogTitle>
                        <DialogDescription>Una carpeta de documentos de un área de la empresa.</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="rname">Nombre</Label>
                        <Input
                            id="rname"
                            value={form.data.name}
                            onChange={(e) => form.setData('name', e.target.value)}
                            placeholder="Ej: Recursos Humanos"
                        />
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="rdesc">Descripción</Label>
                        <Input id="rdesc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        <InputError message={form.errors.description} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {resource ? 'Guardar cambios' : 'Crear recurso'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

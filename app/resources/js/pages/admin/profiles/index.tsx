import { ACCESS_LABEL, AccessBadge, Tag, type Access } from '@/components/access-badge';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type MenuItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Crown, Pencil, Plus, Trash2, Users } from 'lucide-react';
import { useState, type FormEvent } from 'react';

// ─── Tipos: la forma que arma Admin\ProfileController@index ────────────────
type ProfileRow = {
    id: number;
    name: string;
    description: string | null;
    is_admin: boolean;
    users_count: number;
    menus: string[]; // claves de menú
    resources: { id: string; access: Access }[];
};

type Props = {
    profiles: ProfileRow[];
    menuOptions: MenuItem[];
    resourceOptions: { id: string; name: string }[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Administración', href: '/admin/profiles' },
    { title: 'Perfiles', href: '/admin/profiles' },
];

export default function ProfilesIndex({ profiles, menuOptions, resourceOptions }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<ProfileRow | 'new' | null>(null);

    const menuLabel = (key: string) => menuOptions.find((m) => m.key === key)?.label ?? key;
    const resourceName = (id: string) => resourceOptions.find((r) => r.id === id)?.name ?? '—';

    function remove(profile: ProfileRow) {
        if (!confirm(`¿Eliminar el perfil ${profile.name}?`)) return;
        router.delete(`/admin/profiles/${profile.id}`, { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Perfiles" />

            <div className="flex flex-1 flex-col gap-4 p-6">
                <PageHeader
                    title="Perfiles"
                    description="Un perfil agrupa permisos: qué menús ve y a qué recursos accede (lectura o gestión)."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus /> Nuevo perfil
                        </Button>
                    }
                />

                {errors.general && (
                    <p className="border-destructive/30 bg-destructive/10 text-destructive rounded-md border px-3 py-2 text-sm">{errors.general}</p>
                )}

                <div className="grid gap-4 lg:grid-cols-2">
                    {profiles.map((p) => (
                        <div key={p.id} className="bg-card flex flex-col gap-3 rounded-md border p-4">
                            <div className="flex items-start justify-between gap-2">
                                <div>
                                    <h2 className="flex items-center gap-2 font-semibold">
                                        {p.is_admin && <Crown className="size-4 text-amber-500" />}
                                        {p.name}
                                    </h2>
                                    {p.description && <p className="text-muted-foreground text-sm">{p.description}</p>}
                                </div>
                                <div className="flex shrink-0 items-center gap-1">
                                    <span
                                        className="text-muted-foreground mr-2 inline-flex items-center gap-1 text-xs"
                                        title="Usuarios con este perfil"
                                    >
                                        <Users className="size-3.5" /> {p.users_count}
                                    </span>
                                    <Button variant="ghost" size="icon" onClick={() => setEditing(p)} title="Editar">
                                        <Pencil />
                                    </Button>
                                    {!p.is_admin && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => remove(p)}
                                            title="Eliminar"
                                            className="hover:text-destructive"
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </div>
                            </div>

                            <div>
                                <p className="text-muted-foreground mb-1 text-xs font-medium tracking-wide uppercase">Menús</p>
                                <div className="flex flex-wrap gap-1">
                                    <Tag>Inicio</Tag>
                                    {p.menus.map((m) => (
                                        <Tag key={m}>{menuLabel(m)}</Tag>
                                    ))}
                                </div>
                            </div>

                            <div>
                                <p className="text-muted-foreground mb-1 text-xs font-medium tracking-wide uppercase">Recursos</p>
                                <div className="flex flex-wrap gap-1">
                                    {p.is_admin ? (
                                        <AccessBadge name="Todos los recursos" access="manage" />
                                    ) : p.resources.length === 0 ? (
                                        <span className="text-muted-foreground text-xs">Ninguno</span>
                                    ) : (
                                        p.resources.map((r) => <AccessBadge key={r.id} name={resourceName(r.id)} access={r.access} />)
                                    )}
                                </div>
                            </div>
                        </div>
                    ))}
                </div>
            </div>

            {editing && (
                <ProfileDialog
                    profile={editing === 'new' ? null : editing}
                    menuOptions={menuOptions}
                    resourceOptions={resourceOptions}
                    onClose={() => setEditing(null)}
                />
            )}
        </AppLayout>
    );
}

/** Formulario de perfil: datos + menús (checkboxes) + recursos (nivel por recurso). */
function ProfileDialog({
    profile,
    menuOptions,
    resourceOptions,
    onClose,
}: {
    profile: ProfileRow | null;
    menuOptions: MenuItem[];
    resourceOptions: Props['resourceOptions'];
    onClose: () => void;
}) {
    // Recursos como mapa {id_recurso: "" | "read" | "manage"} ("" = sin acceso)
    const initialResources: Record<string, string> = {};
    for (const r of resourceOptions) {
        initialResources[r.id] = profile?.resources.find((x) => x.id === r.id)?.access ?? '';
    }

    const form = useForm({
        name: profile?.name ?? '',
        description: profile?.description ?? '',
        menus: profile?.menus ?? [],
        resources: initialResources,
    });

    const locked = profile?.is_admin ?? false; // el perfil Administrador siempre ve todo

    function toggleMenu(key: string, checked: boolean) {
        form.setData('menus', checked ? [...form.data.menus, key] : form.data.menus.filter((m) => m !== key));
    }

    function submit(e: FormEvent) {
        e.preventDefault();
        // El backend espera resources: [{id, access}], solo los que tienen acceso
        form.transform((data) => ({
            ...data,
            resources: Object.entries(data.resources)
                .filter(([, access]) => access !== '')
                .map(([id, access]) => ({ id, access })),
        }));

        const options = { preserveScroll: true, onSuccess: onClose };
        if (profile) form.put(`/admin/profiles/${profile.id}`, options);
        else form.post('/admin/profiles', options);
    }

    const groups = ['Principal', 'Administración'] as const;

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-2xl">
                <form onSubmit={submit} className="space-y-5">
                    <DialogHeader>
                        <DialogTitle>{profile ? `Editar perfil: ${profile.name}` : 'Nuevo perfil'}</DialogTitle>
                        <DialogDescription>
                            {locked
                                ? 'El perfil Administrador ve todos los menús y recursos; solo se edita su nombre y descripción.'
                                : 'Elige qué menús ve y a qué recursos accede.'}
                        </DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="pname">Nombre</Label>
                            <Input id="pname" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                            <InputError message={form.errors.name} />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="pdesc">Descripción</Label>
                            <Input id="pdesc" value={form.data.description} onChange={(e) => form.setData('description', e.target.value)} />
                        </div>
                    </div>

                    {!locked && (
                        <>
                            {/* ─── Menús ─── */}
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-semibold">Menús que ve</legend>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    {groups.map((g) => (
                                        <div key={g} className="rounded-md border p-3">
                                            <p className="text-muted-foreground mb-2 text-xs font-medium tracking-wide uppercase">{g}</p>
                                            <div className="space-y-2">
                                                {menuOptions
                                                    .filter((m) => m.group === g)
                                                    .map((m) => (
                                                        <label key={m.key} className="flex items-center gap-2 text-sm">
                                                            <Checkbox
                                                                checked={form.data.menus.includes(m.key)}
                                                                onCheckedChange={(c) => toggleMenu(m.key, c === true)}
                                                            />
                                                            {m.label}
                                                        </label>
                                                    ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>
                            </fieldset>

                            {/* ─── Recursos ─── */}
                            <fieldset className="space-y-2">
                                <legend className="text-sm font-semibold">Recursos (carpetas)</legend>
                                {resourceOptions.length === 0 ? (
                                    <p className="text-muted-foreground text-sm">No hay recursos creados todavía.</p>
                                ) : (
                                    <div className="divide-y rounded-md border">
                                        {resourceOptions.map((r) => (
                                            <div key={r.id} className="flex items-center justify-between gap-2 px-3 py-2 text-sm">
                                                <span>{r.name}</span>
                                                <select
                                                    value={form.data.resources[r.id]}
                                                    onChange={(e) => form.setData('resources', { ...form.data.resources, [r.id]: e.target.value })}
                                                    className="border-input h-8 rounded-md border bg-transparent px-2 text-sm"
                                                >
                                                    <option value="">Sin acceso</option>
                                                    <option value="read">{ACCESS_LABEL.read} (ver y preguntar)</option>
                                                    <option value="manage">{ACCESS_LABEL.manage} (además subir y borrar)</option>
                                                </select>
                                            </div>
                                        ))}
                                    </div>
                                )}
                                <InputError message={form.errors.resources} />
                            </fieldset>
                        </>
                    )}

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {profile ? 'Guardar cambios' : 'Crear perfil'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

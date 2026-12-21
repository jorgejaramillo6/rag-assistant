import { AccessBadge, Tag, type Access } from '@/components/access-badge';
import InputError from '@/components/input-error';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Pencil, Plus, ShieldAlert, ShieldCheck, Trash2 } from 'lucide-react';
import { useState, type FormEvent } from 'react';

// ─── Tipos: la forma que arma Admin\UserController@index ───────────────────
type UserRow = {
    id: number;
    name: string;
    email: string;
    profile: { id: number; name: string; is_admin: boolean } | null;
    menus: string[]; // etiquetas de los menús que resultan del perfil
    resources: { name: string; access: Access }[];
    is_self: boolean;
    created_at: string;
};

type Props = {
    users: UserRow[];
    profiles: { id: number; name: string }[];
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Administración', href: '/admin/users' },
    { title: 'Usuarios', href: '/admin/users' },
];

export default function UsersIndex({ users, profiles }: Props) {
    const { errors } = usePage<{ errors: Record<string, string> }>().props;
    const [editing, setEditing] = useState<UserRow | 'new' | null>(null);

    function remove(user: UserRow) {
        if (!confirm(`¿Eliminar al usuario ${user.name}?`)) return;
        router.delete(`/admin/users/${user.id}`, { preserveScroll: true });
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Usuarios" />

            <div className="flex flex-1 flex-col gap-4 p-6">
                <PageHeader
                    title="Usuarios"
                    description="Cada usuario tiene un perfil; el perfil define qué menús ve y a qué recursos accede."
                    actions={
                        <Button onClick={() => setEditing('new')}>
                            <Plus /> Nuevo usuario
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
                                <th className="px-4 py-3 font-medium">Usuario</th>
                                <th className="px-4 py-3 font-medium">Perfil</th>
                                <th className="px-4 py-3 font-medium">Menús visibles</th>
                                <th className="px-4 py-3 font-medium">Recursos</th>
                                <th className="px-4 py-3" />
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {users.map((u) => (
                                <tr key={u.id} className="hover:bg-muted/30 align-top">
                                    <td className="px-4 py-3">
                                        <p className="font-medium">
                                            {u.name} {u.is_self && <span className="text-muted-foreground text-xs">(tú)</span>}
                                        </p>
                                        <p className="text-muted-foreground text-xs">{u.email}</p>
                                    </td>
                                    <td className="px-4 py-3">
                                        {u.profile ? (
                                            <span className="inline-flex items-center gap-1 font-medium">
                                                <ShieldCheck
                                                    className={u.profile.is_admin ? 'text-primary size-4' : 'text-muted-foreground size-4'}
                                                />
                                                {u.profile.name}
                                            </span>
                                        ) : (
                                            <span className="inline-flex items-center gap-1 text-amber-600">
                                                <ShieldAlert className="size-4" /> Sin perfil
                                            </span>
                                        )}
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex max-w-xs flex-wrap gap-1">
                                            <Tag>Inicio</Tag>
                                            {u.menus.map((m) => (
                                                <Tag key={m}>{m}</Tag>
                                            ))}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex max-w-sm flex-wrap gap-1">
                                            {u.resources.length === 0 ? (
                                                <span className="text-muted-foreground text-xs">Ninguno</span>
                                            ) : (
                                                u.resources.map((r) => <AccessBadge key={r.name} name={r.name} access={r.access} />)
                                            )}
                                        </div>
                                    </td>
                                    <td className="px-4 py-3">
                                        <div className="flex justify-end gap-1">
                                            <Button variant="ghost" size="icon" onClick={() => setEditing(u)} title="Editar">
                                                <Pencil />
                                            </Button>
                                            {!u.is_self && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    onClick={() => remove(u)}
                                                    title="Eliminar"
                                                    className="hover:text-destructive"
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>

            {editing && <UserDialog user={editing === 'new' ? null : editing} profiles={profiles} onClose={() => setEditing(null)} />}
        </AppLayout>
    );
}

/** Formulario de crear / editar usuario. */
function UserDialog({ user, profiles, onClose }: { user: UserRow | null; profiles: Props['profiles']; onClose: () => void }) {
    const form = useForm({
        name: user?.name ?? '',
        email: user?.email ?? '',
        password: '',
        profile_id: user?.profile ? String(user.profile.id) : '',
    });

    function submit(e: FormEvent) {
        e.preventDefault();
        // "" en el select = sin perfil → null para el backend
        form.transform((data) => ({ ...data, profile_id: data.profile_id === '' ? null : Number(data.profile_id) }));

        const options = { preserveScroll: true, onSuccess: onClose };
        if (user) form.put(`/admin/users/${user.id}`, options);
        else form.post('/admin/users', options);
    }

    return (
        <Dialog open onOpenChange={(open) => !open && onClose()}>
            <DialogContent>
                <form onSubmit={submit} className="space-y-4">
                    <DialogHeader>
                        <DialogTitle>{user ? 'Editar usuario' : 'Nuevo usuario'}</DialogTitle>
                        <DialogDescription>El perfil define sus menús y recursos.</DialogDescription>
                    </DialogHeader>

                    <div className="grid gap-2">
                        <Label htmlFor="name">Nombre</Label>
                        <Input id="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                        <InputError message={form.errors.name} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Correo</Label>
                        <Input id="email" type="email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                        <InputError message={form.errors.email} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">{user ? 'Nueva contraseña (opcional)' : 'Contraseña inicial'}</Label>
                        <Input
                            id="password"
                            type="password"
                            autoComplete="new-password"
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                        />
                        <InputError message={form.errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="profile">Perfil</Label>
                        <select
                            id="profile"
                            value={form.data.profile_id}
                            onChange={(e) => form.setData('profile_id', e.target.value)}
                            className="border-input h-9 rounded-md border bg-transparent px-3 text-sm"
                        >
                            <option value="">Sin perfil (no ve nada)</option>
                            {profiles.map((p) => (
                                <option key={p.id} value={p.id}>
                                    {p.name}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.profile_id} />
                    </div>

                    <DialogFooter>
                        <Button type="button" variant="outline" onClick={onClose}>
                            Cancelar
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {user ? 'Guardar cambios' : 'Crear usuario'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
import { Bot, FileStack, FileText, Folder, Loader2, ShieldAlert, ShieldCheck, Users, type LucideIcon } from 'lucide-react';

// ─── Tipos: la forma que arma DashboardController ─────────────────────────
type Props = {
    stats: { documents: number; pages: number; resources: number; processing: number };
    resources: { id: string; name: string; description: string | null; documents: number }[];
    admin: { users: number; profiles: number; without_profile: number } | null;
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Inicio', href: '/dashboard' }];

function Stat({ icon: Icon, label, value, hint }: { icon: LucideIcon; label: string; value: number | string; hint?: string }) {
    return (
        <div className="bg-card rounded-md border p-4">
            <div className="flex items-center justify-between">
                <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{label}</p>
                <Icon className="text-primary size-4" />
            </div>
            <p className="mt-2 text-2xl font-semibold tabular-nums">{value}</p>
            {hint && <p className="text-muted-foreground mt-1 text-xs">{hint}</p>}
        </div>
    );
}

export default function Dashboard({ stats, resources, admin }: Props) {
    const { auth } = usePage<SharedData>().props;
    const canChat = auth.menus.some((m) => m.key === 'chat');
    const firstName = auth.user.name.split(' ')[0];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Inicio" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <PageHeader
                    title={`Hola, ${firstName}`}
                    description="Resumen de la documentación a la que tienes acceso según tu perfil."
                    actions={
                        canChat && (
                            <Button asChild>
                                <Link href="/chat">
                                    <Bot /> Preguntar al asistente
                                </Link>
                            </Button>
                        )
                    }
                />

                {/* Usuario sin perfil: no ve nada hasta que un administrador le asigne uno */}
                {!auth.profile && (
                    <div className="flex items-start gap-3 rounded-md border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-800 dark:bg-amber-950 dark:text-amber-200">
                        <ShieldAlert className="mt-0.5 size-5 shrink-0" />
                        <div>
                            <p className="font-medium">Tu cuenta aún no tiene un perfil asignado.</p>
                            <p>Pídele a un administrador que te asigne uno para ver documentos y usar el asistente.</p>
                        </div>
                    </div>
                )}

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Stat icon={FileText} label="Documentos disponibles" value={stats.documents} />
                    <Stat icon={FileStack} label="Páginas indexadas" value={stats.pages.toLocaleString('es-CL')} />
                    <Stat icon={Folder} label="Recursos accesibles" value={stats.resources} />
                    <Stat icon={Loader2} label="En procesamiento" value={stats.processing} hint="PDFs en cola o procesándose" />
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    {/* Recursos del usuario */}
                    <section className="bg-card rounded-md border lg:col-span-2">
                        <header className="border-b px-4 py-3">
                            <h2 className="font-semibold">Mis recursos</h2>
                            <p className="text-muted-foreground text-xs">Carpetas a las que tu perfil da acceso.</p>
                        </header>
                        {resources.length === 0 ? (
                            <p className="text-muted-foreground px-4 py-6 text-sm">No tienes recursos asignados.</p>
                        ) : (
                            <ul className="divide-y">
                                {resources.map((r) => (
                                    <li key={r.id} className="flex items-center gap-3 px-4 py-3">
                                        <div className="bg-primary/10 text-primary flex size-9 items-center justify-center rounded-md">
                                            <Folder className="size-4" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <p className="font-medium">{r.name}</p>
                                            {r.description && <p className="text-muted-foreground truncate text-xs">{r.description}</p>}
                                        </div>
                                        <span className="text-muted-foreground text-sm tabular-nums">
                                            {r.documents} {r.documents === 1 ? 'documento' : 'documentos'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>

                    {/* Panel de administración (solo admin) */}
                    {admin && (
                        <section className="bg-card rounded-md border">
                            <header className="border-b px-4 py-3">
                                <h2 className="font-semibold">Administración</h2>
                                <p className="text-muted-foreground text-xs">Estado de usuarios y permisos.</p>
                            </header>
                            <dl className="divide-y text-sm">
                                <div className="flex items-center justify-between px-4 py-3">
                                    <dt className="text-muted-foreground flex items-center gap-2">
                                        <Users className="size-4" /> Usuarios
                                    </dt>
                                    <dd className="font-semibold tabular-nums">{admin.users}</dd>
                                </div>
                                <div className="flex items-center justify-between px-4 py-3">
                                    <dt className="text-muted-foreground flex items-center gap-2">
                                        <ShieldCheck className="size-4" /> Perfiles
                                    </dt>
                                    <dd className="font-semibold tabular-nums">{admin.profiles}</dd>
                                </div>
                                <div className="flex items-center justify-between px-4 py-3">
                                    <dt className="text-muted-foreground flex items-center gap-2">
                                        <ShieldAlert className="size-4" /> Sin perfil
                                    </dt>
                                    <dd
                                        className={
                                            admin.without_profile > 0 ? 'font-semibold text-amber-600 tabular-nums' : 'font-semibold tabular-nums'
                                        }
                                    >
                                        {admin.without_profile}
                                    </dd>
                                </div>
                            </dl>
                            <div className="border-t p-3">
                                <Button variant="outline" size="sm" asChild className="w-full">
                                    <Link href="/admin/users">Ir a Usuarios</Link>
                                </Button>
                            </div>
                        </section>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

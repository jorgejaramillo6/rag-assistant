import AppLogoIcon from '@/components/app-logo-icon';
import { Link } from '@inertiajs/react';
import { FileSearch, Lock, Quote } from 'lucide-react';

interface AuthLayoutProps {
    children: React.ReactNode;
    title?: string;
    description?: string;
}

/** Puntos de valor que se muestran en el panel de marca. */
const FEATURES = [
    { icon: FileSearch, title: 'Respuestas con fuente', text: 'Cada respuesta indica el documento y la página de donde sale.' },
    { icon: Lock, title: 'Acceso por perfil', text: 'Cada persona ve solo los recursos de su área.' },
    { icon: Quote, title: 'Privado por diseño', text: 'El modelo de IA corre en servidores propios: tus datos no salen.' },
];

export default function AuthSplitLayout({ children, title, description }: AuthLayoutProps) {
    return (
        <div className="grid min-h-dvh lg:grid-cols-2">
            {/* ─── Panel de marca (solo pantallas grandes) ─── */}
            <div className="bg-sidebar relative hidden flex-col justify-between overflow-hidden p-10 text-white lg:flex">
                {/* Patrón sutil de fondo */}
                <div className="pointer-events-none absolute inset-0 bg-[radial-gradient(circle_at_20%_20%,rgba(56,152,236,0.25),transparent_45%),radial-gradient(circle_at_80%_80%,rgba(56,152,236,0.15),transparent_40%)]" />

                <Link href="/" className="relative flex items-center gap-3">
                    <div className="bg-sidebar-primary flex size-10 items-center justify-center rounded-md">
                        <AppLogoIcon className="size-6" />
                    </div>
                    <div className="leading-tight">
                        <p className="font-semibold">Portal Documental</p>
                        <p className="text-sm text-white/60">Asistente corporativo</p>
                    </div>
                </Link>

                <div className="relative space-y-8">
                    <h2 className="max-w-md text-3xl leading-tight font-semibold">El conocimiento de tu empresa, a una pregunta de distancia.</h2>
                    <ul className="space-y-5">
                        {FEATURES.map((f) => (
                            <li key={f.title} className="flex gap-3">
                                <f.icon className="text-sidebar-primary mt-0.5 size-5 shrink-0" />
                                <div>
                                    <p className="font-medium">{f.title}</p>
                                    <p className="text-sm text-white/60">{f.text}</p>
                                </div>
                            </li>
                        ))}
                    </ul>
                </div>

                <p className="relative text-xs text-white/40">Proyecto de portafolio · datos de ejemplo ficticios</p>
            </div>

            {/* ─── Formulario ─── */}
            <div className="bg-background flex items-center justify-center px-6 py-12">
                <div className="w-full max-w-sm space-y-6">
                    <Link href="/" className="text-primary flex items-center gap-2 lg:hidden">
                        <AppLogoIcon className="size-8" />
                        <span className="text-foreground font-semibold">Portal Documental</span>
                    </Link>
                    <div className="space-y-1">
                        <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
                        <p className="text-muted-foreground text-sm">{description}</p>
                    </div>
                    {children}
                </div>
            </div>
        </div>
    );
}

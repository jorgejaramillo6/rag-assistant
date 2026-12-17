import AppLogoIcon from './app-logo-icon';

/** Marca de la plataforma (ficticia) en el menú lateral. */
export default function AppLogo() {
    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md">
                <AppLogoIcon className="size-5" />
            </div>
            <div className="ml-1 grid flex-1 text-left leading-tight">
                <span className="truncate text-sm font-semibold text-white">Portal Documental</span>
                <span className="text-sidebar-foreground/70 truncate text-xs">Asistente corporativo</span>
            </div>
        </>
    );
}

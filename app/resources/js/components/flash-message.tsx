import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { CheckCircle2, X } from 'lucide-react';
import { useEffect, useState } from 'react';

/** Aviso de éxito de los mantenedores ("Usuario creado."). Se oculta solo a los 4 s. */
export function FlashMessage() {
    const { flash } = usePage<SharedData>().props;
    const [visible, setVisible] = useState<string | null>(null);

    useEffect(() => {
        if (!flash.success) return;
        setVisible(flash.success);
        const id = setTimeout(() => setVisible(null), 4000);
        return () => clearTimeout(id);
    }, [flash.success]);

    if (!visible) return null;

    return (
        <div className="fixed right-4 bottom-4 z-50 flex items-center gap-2 rounded-md border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 shadow-lg dark:border-emerald-900 dark:bg-emerald-950 dark:text-emerald-200">
            <CheckCircle2 className="size-4" />
            {visible}
            <button type="button" onClick={() => setVisible(null)} className="ml-2 opacity-60 hover:opacity-100" aria-label="Cerrar">
                <X className="size-4" />
            </button>
        </div>
    );
}

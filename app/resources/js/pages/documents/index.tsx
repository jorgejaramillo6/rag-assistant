import { Head, router } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, FileText, Loader2, Trash2, Upload } from 'lucide-react';
import { useEffect, useRef, useState, type DragEvent } from 'react';

import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';

// ─── Tipos: la misma forma que arma el map() del DocumentController ─────────
type DocumentStatus = 'pending' | 'processing' | 'ready' | 'failed';

type DocumentItem = {
    id: string;
    name: string;
    collection: string; // nombre del recurso (carpeta)
    size_bytes: number;
    pages: number | null;
    status: DocumentStatus;
    status_label: string;
    finished: boolean;
    error: string | null;
    created_at: string;
    can_delete: boolean; // admin, o perfil con "Gestión" en ese recurso
};

/** Recurso donde el usuario puede subir (el backend ya filtró por permisos). */
type UploadCollection = { id: string; name: string };

type Props = {
    documents: DocumentItem[];
    uploadCollections: UploadCollection[];
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Documentos', href: '/documents' }];

/** Cada cuánto preguntamos por el estado mientras haya documentos procesándose. */
const POLL_MS = 3000;

/** Color del badge según el estado (variantes que trae el componente Badge). */
const badgeVariant: Record<DocumentStatus, 'default' | 'secondary' | 'destructive' | 'outline'> = {
    pending: 'secondary',
    processing: 'outline',
    ready: 'default',
    failed: 'destructive',
};

/** 1536000 → "1.5 MB" */
function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${Math.round(bytes / 1024)} KB`;
    return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

export default function DocumentsIndex({ documents, uploadCollections }: Props) {
    const inputRef = useRef<HTMLInputElement>(null);
    // Recurso destino de la subida (por defecto, el primero disponible)
    const [collectionId, setCollectionId] = useState(uploadCollections[0]?.id ?? '');
    const canUpload = uploadCollections.length > 0; // los lectores no pueden subir
    const [dragging, setDragging] = useState(false); // ¿hay un archivo encima de la zona?
    const [progress, setProgress] = useState<number | null>(null); // % de subida (null = no subiendo)
    const [error, setError] = useState<string | null>(null);

    const uploading = progress !== null;
    const hasUnfinished = documents.some((d) => !d.finished);

    // ─── Polling: solo mientras haya algo "En cola" o "Procesando" ──────────
    useEffect(() => {
        if (!hasUnfinished) return;

        const id = setInterval(() => {
            // Pide al servidor SOLO la prop "documents" (partial reload)
            router.reload({ only: ['documents'] });
        }, POLL_MS);

        // Al desmontar o cuando ya no hay pendientes, se detiene el intervalo
        return () => clearInterval(id);
    }, [hasUnfinished]);

    // ─── Subida ─────────────────────────────────────────────────────────────
    function upload(file: File | undefined) {
        if (!file) return;
        setError(null);
        setProgress(0);

        router.post(
            '/documents',
            { file, collection_id: collectionId },
            {
                forceFormData: true, // multipart/form-data, necesario para archivos
                preserveScroll: true,
                onProgress: (e) => setProgress(e?.percentage ?? 0),
                // Errores de validación del controller ("Este documento ya está en…", etc.)
                onError: (errors) => setError(errors.file ?? errors.collection_id ?? 'No se pudo subir el archivo.'),
                onFinish: () => {
                    setProgress(null);
                    if (inputRef.current) inputRef.current.value = ''; // permite re-elegir el mismo archivo
                },
            },
        );
    }

    // ─── Borrar ─────────────────────────────────────────────────────────────
    function remove(doc: DocumentItem) {
        if (!confirm(`¿Borrar «${doc.name}»? Se elimina el archivo y todo lo que se aprendió de él.`)) return;
        router.delete(`/documents/${doc.id}`, { preserveScroll: true });
    }

    function handleDrop(e: DragEvent<HTMLDivElement>) {
        e.preventDefault(); // sin esto el navegador abre el PDF en la pestaña
        setDragging(false);
        upload(e.dataTransfer.files[0]);
    }

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Documentos" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                {/* ─── Zona de subida (solo admin y editores) ─────────────── */}
                {canUpload && (
                    <Card>
                        <CardHeader>
                            <CardTitle>Subir documento</CardTitle>
                            <CardDescription>El PDF se procesa en segundo plano; puedes seguir usando la app.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {/* Recurso destino */}
                            <label className="flex items-center gap-2 text-sm">
                                <span className="font-medium">Recurso:</span>
                                <select
                                    value={collectionId}
                                    onChange={(e) => setCollectionId(e.target.value)}
                                    className="rounded-md border bg-transparent px-2 py-1 text-sm"
                                >
                                    {uploadCollections.map((c) => (
                                        <option key={c.id} value={c.id}>
                                            {c.name}
                                        </option>
                                    ))}
                                </select>
                            </label>

                            <div
                                role="button"
                                tabIndex={0}
                                onClick={() => inputRef.current?.click()}
                                onKeyDown={(e) => (e.key === 'Enter' || e.key === ' ') && inputRef.current?.click()}
                                onDragOver={(e) => {
                                    e.preventDefault();
                                    setDragging(true);
                                }}
                                onDragLeave={() => setDragging(false)}
                                onDrop={handleDrop}
                                className={cn(
                                    'flex cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed p-10 text-center transition-colors',
                                    dragging ? 'border-primary bg-primary/5' : 'border-muted-foreground/25 hover:border-primary/50',
                                    uploading && 'pointer-events-none opacity-60',
                                )}
                            >
                                {uploading ? (
                                    <Loader2 className="text-muted-foreground size-8 animate-spin" />
                                ) : (
                                    <Upload className="text-muted-foreground size-8" />
                                )}
                                <p className="font-medium">
                                    {uploading ? `Subiendo… ${progress}%` : 'Arrastra un PDF aquí o haz clic para elegirlo'}
                                </p>
                                <p className="text-muted-foreground text-sm">Máximo 10 MB · PDF con texto (no escaneado)</p>

                                {/* Input real, escondido: la zona de arriba lo "clickea" */}
                                <input
                                    ref={inputRef}
                                    type="file"
                                    accept="application/pdf"
                                    className="hidden"
                                    onChange={(e) => upload(e.target.files?.[0])}
                                />
                            </div>

                            {error && (
                                <p className="text-destructive mt-3 flex items-center gap-2 text-sm">
                                    <AlertCircle className="size-4" />
                                    {error}
                                </p>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* ─── Lista de documentos ────────────────────────────────── */}
                <Card>
                    <CardHeader>
                        <CardTitle>Documentos</CardTitle>
                        <CardDescription>De los recursos a los que tiene acceso tu perfil.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {documents.length === 0 ? (
                            <p className="text-muted-foreground text-sm">
                                {canUpload
                                    ? 'Todavía no hay documentos.'
                                    : 'Tu perfil todavía no tiene recursos asignados. Pídeselo a un administrador.'}
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {documents.map((doc) => (
                                    <li key={doc.id} className="flex items-start gap-3 py-3">
                                        <FileText className="text-muted-foreground mt-0.5 size-5 shrink-0" />

                                        <div className="min-w-0 flex-1">
                                            <p className="truncate font-medium">{doc.name}</p>
                                            <p className="text-muted-foreground text-sm">
                                                <span className="font-medium">{doc.collection}</span>
                                                {' · '}
                                                {formatBytes(doc.size_bytes)}
                                                {doc.pages !== null && ` · ${doc.pages} páginas`}
                                                {' · '}
                                                {new Date(doc.created_at).toLocaleString('es-CL')}
                                            </p>
                                            {doc.status === 'failed' && doc.error && <p className="text-destructive mt-1 text-sm">{doc.error}</p>}
                                        </div>

                                        <Badge variant={badgeVariant[doc.status]} className="shrink-0 gap-1">
                                            {doc.status === 'processing' && <Loader2 className="size-3 animate-spin" />}
                                            {doc.status === 'ready' && <CheckCircle2 className="size-3" />}
                                            {doc.status_label}
                                        </Badge>

                                        {doc.can_delete && (
                                            <button
                                                type="button"
                                                onClick={() => remove(doc)}
                                                title="Borrar documento"
                                                className="text-muted-foreground hover:bg-destructive/10 hover:text-destructive shrink-0 rounded p-1"
                                            >
                                                <Trash2 className="size-4" />
                                            </button>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}

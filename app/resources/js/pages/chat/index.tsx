import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Bot, FileText, Loader2, MessageSquarePlus, Search, Send, Sparkles, Square, Target, User, Wrench, X } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Asistente', href: '/chat' }];

// ---------- Tipos ----------

// Una fuente = un fragmento que encontró la búsqueda híbrida
type Source = { n: number; document_id: string; document: string; page: number; excerpt: string };

// Un documento al que se le puede preguntar (catálogo y alcance)
type DocumentRef = { id: string; title: string };
type CatalogDocument = DocumentRef & { resource: string };

// Lo que el asistente entendió antes de buscar (paso ① del backend)
// tools: en modo "llamado a funciones", qué herramientas eligió el modelo
type ToolCall = { name: string; arguments: Record<string, unknown> };
type Understanding = { intent: 'documents' | 'smalltalk' | 'catalog'; question: string; search_query: string; tools?: ToolCall[] };

type Message = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
    sources: Source[];
    understanding?: Understanding & { completed: boolean }; // completed = completó un seguimiento
    scope?: DocumentRef; // documento en el que buscó (elegido o nombrado en la pregunta)
    catalog?: CatalogDocument[]; // lista de documentos (se dibuja clickeable)
    status: 'streaming' | 'done' | 'error';
    seconds?: number;
};

// Los eventos que manda ChatController (uno por línea)
type StreamEvent =
    | { type: 'conversation'; id: string }
    | ({ type: 'understanding' } & Understanding)
    | { type: 'scope'; document: DocumentRef }
    | { type: 'catalog'; documents: CatalogDocument[] }
    | { type: 'sources'; sources: Source[] }
    | { type: 'token'; text: string }
    | { type: 'done'; seconds: number }
    | { type: 'error'; message: string };

const SUGGESTIONS = [
    'Hola, ¿qué puedes hacer?',
    '¿Qué documentos puedo ver?',
    '¿Cuántos días de vacaciones tengo?',
    '¿Puedo trabajar desde mi casa?',
];

// ---------- Utilidades ----------

// Laravel deja el token CSRF en la cookie XSRF-TOKEN.
// Hay que devolverlo en el header X-XSRF-TOKEN para que acepte el POST.
function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

// Convierte "texto [1] más texto [2]" en texto + chips resaltados.
// Al pasar el mouse sobre un chip se ve el documento y la página.
function renderWithCitations(text: string, sources: Source[]): ReactNode[] {
    return text.split(/(\[\d+\])/g).map((part, i) => {
        const match = part.match(/^\[(\d+)\]$/);
        if (!match) return part; // texto normal

        const source = sources.find((s) => s.n === Number(match[1]));
        return (
            <span
                key={i}
                title={source ? `${source.document}, pág. ${source.page}` : undefined}
                className="bg-primary/10 text-primary mx-0.5 inline-flex items-center rounded px-1.5 text-xs font-semibold"
            >
                {match[1]}
            </span>
        );
    });
}

// ---------- Página ----------

export default function Chat() {
    const [messages, setMessages] = useState<Message[]>([]);
    const [input, setInput] = useState('');
    const [loading, setLoading] = useState(false);
    // Conversación actual en el servidor (null = la próxima pregunta abre una nueva)
    const [conversationId, setConversationId] = useState<string | null>(null);
    // Documento elegido: las preguntas se buscan SOLO en él (null = en todos los míos)
    const [scope, setScope] = useState<DocumentRef | null>(null);
    const inputRef = useRef<HTMLTextAreaElement>(null);

    const abortRef = useRef<AbortController | null>(null); // para el botón "Detener"
    const bottomRef = useRef<HTMLDivElement>(null); // para hacer scroll al final
    const nextId = useRef(1);

    // Cada vez que cambia un mensaje (llega un token), bajamos al final
    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages]);

    // Actualiza UN mensaje sin tocar los demás
    const updateMessage = (id: number, change: (m: Message) => Partial<Message>) =>
        setMessages((prev) => prev.map((m) => (m.id === id ? { ...m, ...change(m) } : m)));

    async function ask(question: string) {
        const text = question.trim();
        if (!text || loading) return;

        // 1) Agregamos la burbuja del usuario y una burbuja vacía del asistente
        const userId = nextId.current++;
        const botId = nextId.current++;
        setMessages((prev) => [
            ...prev,
            { id: userId, role: 'user', content: text, sources: [], status: 'done' },
            { id: botId, role: 'assistant', content: '', sources: [], status: 'streaming' },
        ]);
        setInput('');
        setLoading(true);

        const controller = new AbortController();
        abortRef.current = controller;

        try {
            // 2) POST con fetch (no Inertia: Inertia espera una página, nosotros un stream)
            const res = await fetch('/chat/ask', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json', // así los errores de validación vuelven como JSON 422
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({ question: text, conversation_id: conversationId, document_id: scope?.id ?? null }),
                signal: controller.signal,
            });

            if (!res.ok || !res.body) {
                throw new Error(
                    res.status === 422
                        ? 'La pregunta no es válida (máximo 1000 caracteres).'
                        : res.status === 429
                          ? 'Demasiadas preguntas seguidas, espera un minuto.'
                          : `Error del servidor (${res.status}).`,
                );
            }

            // 3) Leemos el stream por pedazos. Un pedazo puede traer media línea,
            //    por eso guardamos el resto en "buffer" hasta que llegue el "\n".
            const reader = res.body.getReader();
            const decoder = new TextDecoder();
            let buffer = '';

            while (true) {
                const { value, done } = await reader.read();
                if (done) break;

                buffer += decoder.decode(value, { stream: true });
                const lines = buffer.split('\n');
                buffer = lines.pop() ?? ''; // la última puede estar incompleta

                for (const line of lines) {
                    if (!line.trim()) continue;
                    const event = JSON.parse(line) as StreamEvent;

                    switch (event.type) {
                        case 'conversation': {
                            setConversationId(event.id);
                            break;
                        }
                        case 'understanding': {
                            const { intent, question, search_query, tools } = event;
                            const completed = question.trim() !== text;
                            updateMessage(botId, () => ({ understanding: { intent, question, search_query, tools, completed } }));
                            break;
                        }
                        case 'scope': {
                            // El servidor buscó en un documento (lo elegí o lo nombré): queda fijado
                            const document = event.document;
                            setScope(document);
                            updateMessage(botId, () => ({ scope: document }));
                            break;
                        }
                        case 'catalog': {
                            const catalog = event.documents;
                            updateMessage(botId, () => ({ catalog }));
                            break;
                        }
                        case 'sources': {
                            const sources = event.sources;
                            updateMessage(botId, () => ({ sources }));
                            break;
                        }
                        case 'token': {
                            const piece = event.text;
                            updateMessage(botId, (m) => ({ content: m.content + piece }));
                            break;
                        }
                        case 'done': {
                            const seconds = event.seconds;
                            updateMessage(botId, () => ({ status: 'done', seconds }));
                            break;
                        }
                        case 'error': {
                            const message = event.message;
                            updateMessage(botId, () => ({ status: 'error', content: message }));
                            break;
                        }
                    }
                }
            }
        } catch (err) {
            if (controller.signal.aborted) {
                updateMessage(botId, (m) => ({ status: 'done', content: m.content + ' …(detenido)' }));
            } else {
                updateMessage(botId, () => ({
                    status: 'error',
                    content: err instanceof Error ? err.message : 'Error desconocido.',
                }));
            }
        } finally {
            // Si el stream se cortó sin "done", no dejamos la burbuja "escribiendo" para siempre
            updateMessage(botId, (m) => (m.status === 'streaming' ? { status: 'done' } : {}));
            setLoading(false);
            abortRef.current = null;
        }
    }

    // Empieza de cero: la próxima pregunta abre otra conversación (sin la memoria anterior)
    const newConversation = () => {
        setMessages([]);
        setConversationId(null);
        setScope(null);
    };

    // Click en un documento (catálogo o fuente): las próximas preguntas se buscan solo ahí
    const chooseDocument = (document: DocumentRef) => {
        setScope({ id: document.id, title: document.title });
        inputRef.current?.focus();
    };

    const onSubmit = (e: FormEvent) => {
        e.preventDefault();
        void ask(input);
    };

    // Enter envía; Shift+Enter hace salto de línea
    const onKeyDown = (e: KeyboardEvent<HTMLTextAreaElement>) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            void ask(input);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Chat" />

            <div className="flex h-[calc(100svh-5rem)] flex-col">
                {/* ---------- Barra superior ---------- */}
                {messages.length > 0 && (
                    <div className="border-b px-4 py-2">
                        <div className="mx-auto flex max-w-3xl justify-end">
                            <Button variant="outline" size="sm" onClick={newConversation} disabled={loading}>
                                <MessageSquarePlus /> Nueva conversación
                            </Button>
                        </div>
                    </div>
                )}

                {/* ---------- Mensajes ---------- */}
                <div className="flex-1 overflow-y-auto p-4">
                    <div className="mx-auto flex max-w-3xl flex-col gap-6">
                        {messages.length === 0 && (
                            <div className="mt-16 flex flex-col items-center gap-4 text-center">
                                <Bot className="text-muted-foreground size-10" />
                                <div>
                                    <h2 className="text-lg font-semibold">Pregúntale a tus documentos</h2>
                                    <p className="text-muted-foreground text-sm">
                                        Respondo solo con lo que está en tus PDFs y te digo de qué página salió.
                                    </p>
                                </div>
                                <div className="flex flex-wrap justify-center gap-2">
                                    {SUGGESTIONS.map((s) => (
                                        <Button key={s} variant="outline" size="sm" onClick={() => void ask(s)}>
                                            {s}
                                        </Button>
                                    ))}
                                </div>
                            </div>
                        )}

                        {messages.map((m) =>
                            m.role === 'user' ? (
                                // Burbuja del usuario (a la derecha)
                                <div key={m.id} className="flex justify-end gap-3">
                                    <div className="bg-primary text-primary-foreground max-w-[80%] rounded-2xl px-4 py-2 whitespace-pre-wrap">
                                        {m.content}
                                    </div>
                                    <div className="bg-muted flex size-8 shrink-0 items-center justify-center rounded-full">
                                        <User className="size-4" />
                                    </div>
                                </div>
                            ) : (
                                // Burbuja del asistente (a la izquierda) + fuentes
                                <div key={m.id} className="flex gap-3">
                                    <div className="bg-muted flex size-8 shrink-0 items-center justify-center rounded-full">
                                        <Bot className="size-4" />
                                    </div>
                                    <div className="min-w-0 flex-1 space-y-3">
                                        {/* Qué entendió: transparencia sobre CÓMO completó la pregunta y buscó */}
                                        {m.understanding?.intent === 'documents' && (
                                            <div className="text-muted-foreground space-y-0.5 text-xs">
                                                {m.understanding.completed && (
                                                    <p className="flex items-center gap-1">
                                                        <Sparkles className="size-3.5" />
                                                        Entendí: «{m.understanding.question}»
                                                    </p>
                                                )}
                                                {m.scope && (
                                                    <p className="flex items-center gap-1">
                                                        <Target className="size-3.5" />
                                                        Busqué solo en: <span className="text-foreground font-medium">{m.scope.title}</span>
                                                    </p>
                                                )}
                                                {m.understanding.tools?.length ? (
                                                    // Modo herramientas: lo que DECIDIÓ el modelo, paso a paso
                                                    m.understanding.tools.map((t, i) => (
                                                        <p key={i} className="flex items-center gap-1">
                                                            <Wrench className="size-3.5" />
                                                            Usé {t.name.replaceAll('_', ' ')}
                                                            {typeof t.arguments.consulta === 'string' && <>: «{t.arguments.consulta}»</>}
                                                        </p>
                                                    ))
                                                ) : (
                                                    <p className="flex items-center gap-1">
                                                        <Search className="size-3.5" />
                                                        También busqué: «{m.understanding.search_query}»
                                                    </p>
                                                )}
                                            </div>
                                        )}
                                        {m.catalog ? (
                                            <CatalogList documents={m.catalog} onChoose={chooseDocument} />
                                        ) : (
                                            <div className={cn('leading-relaxed whitespace-pre-wrap', m.status === 'error' && 'text-destructive')}>
                                                {m.content ? (
                                                    renderWithCitations(m.content, m.sources)
                                                ) : (
                                                    <span className="text-muted-foreground inline-flex items-center gap-2">
                                                        <Loader2 className="size-4 animate-spin" />
                                                        Buscando en tus documentos…
                                                    </span>
                                                )}
                                                {/* Cursor parpadeante mientras escribe */}
                                                {m.status === 'streaming' && m.content && (
                                                    <span className="bg-foreground/60 ml-0.5 inline-block h-4 w-1.5 animate-pulse align-middle" />
                                                )}
                                            </div>
                                        )}

                                        {/* Fuentes: SIEMPRE visibles, aunque el modelo no cite */}
                                        {m.sources.length > 0 && (
                                            <div className="space-y-2">
                                                <p className="text-muted-foreground text-xs font-medium">Fragmentos consultados</p>
                                                <div className="grid gap-2 sm:grid-cols-2">
                                                    {m.sources.map((s) => (
                                                        <div key={s.n} className="rounded-lg border p-3 text-xs">
                                                            <div className="mb-1 flex items-center gap-2 font-medium">
                                                                <span className="bg-primary/10 text-primary rounded px-1.5">{s.n}</span>
                                                                <button
                                                                    type="button"
                                                                    onClick={() =>
                                                                        chooseDocument({
                                                                            id: s.document_id,
                                                                            title: s.document.replace(/\.pdf$/i, '').replaceAll('_', ' '),
                                                                        })
                                                                    }
                                                                    title="Preguntar solo a este documento"
                                                                    className="hover:text-primary flex min-w-0 items-center gap-1 hover:underline"
                                                                >
                                                                    <FileText className="size-3.5 shrink-0" />
                                                                    <span className="truncate">{s.document}</span>
                                                                </button>
                                                                <span className="text-muted-foreground ml-auto shrink-0">pág. {s.page}</span>
                                                            </div>
                                                            <p className="text-muted-foreground line-clamp-3">{s.excerpt}</p>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {m.seconds !== undefined && <p className="text-muted-foreground text-xs">{m.seconds} s</p>}
                                    </div>
                                </div>
                            ),
                        )}

                        <div ref={bottomRef} />
                    </div>
                </div>

                {/* ---------- Caja de texto ---------- */}
                <form onSubmit={onSubmit} className="border-t p-4">
                    {scope && (
                        <div className="mx-auto mb-2 flex max-w-3xl">
                            <span className="border-primary/30 bg-primary/10 text-primary inline-flex max-w-full items-center gap-1.5 rounded-full border py-1 pr-1 pl-3 text-xs">
                                <Target className="size-3.5 shrink-0" />
                                <span className="truncate">
                                    Buscando solo en: <span className="font-semibold">{scope.title}</span>
                                </span>
                                <button
                                    type="button"
                                    onClick={() => setScope(null)}
                                    title="Buscar en todos mis documentos"
                                    className="hover:bg-primary/20 rounded-full p-0.5"
                                >
                                    <X className="size-3.5" />
                                </button>
                            </span>
                        </div>
                    )}
                    <div className="mx-auto flex max-w-3xl items-end gap-2">
                        <textarea
                            ref={inputRef}
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            onKeyDown={onKeyDown}
                            rows={2}
                            maxLength={1000}
                            placeholder={scope ? `Pregúntale a ${scope.title}…` : 'Escribe tu pregunta…'}
                            className="focus-visible:ring-ring flex-1 resize-none rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2"
                        />
                        {loading ? (
                            <Button type="button" variant="outline" onClick={() => abortRef.current?.abort()}>
                                <Square /> Detener
                            </Button>
                        ) : (
                            <Button type="submit" disabled={!input.trim()}>
                                <Send /> Enviar
                            </Button>
                        )}
                    </div>
                    <p className="text-muted-foreground mx-auto mt-2 max-w-3xl text-xs">
                        Enter para enviar · Shift+Enter para nueva línea · Recuerdo las últimas 3 preguntas de esta conversación
                    </p>
                </form>
            </div>
        </AppLayout>
    );
}

// Catálogo: documentos agrupados por recurso; click = preguntarle solo a ese documento
function CatalogList({ documents, onChoose }: { documents: CatalogDocument[]; onChoose: (d: DocumentRef) => void }) {
    if (documents.length === 0) {
        return <p>Todavía no tienes documentos disponibles. Pide acceso a un recurso al administrador.</p>;
    }

    const groups = Object.entries(
        documents.reduce<Record<string, CatalogDocument[]>>((acc, d) => {
            (acc[d.resource] ??= []).push(d);
            return acc;
        }, {}),
    );

    return (
        <div className="space-y-3">
            <p>
                Puedes consultar {documents.length} {documents.length === 1 ? 'documento' : 'documentos'}. Haz click en uno para preguntarle solo a
                él:
            </p>
            {groups.map(([resource, docs]) => (
                <div key={resource} className="space-y-1.5">
                    <p className="text-muted-foreground text-xs font-medium tracking-wide uppercase">{resource}</p>
                    <div className="flex flex-wrap gap-2">
                        {docs.map((d) => (
                            <Button
                                key={d.id}
                                variant="outline"
                                size="sm"
                                className="h-auto py-1.5 text-left whitespace-normal"
                                onClick={() => onChoose(d)}
                            >
                                <FileText className="shrink-0" />
                                {d.title}
                            </Button>
                        ))}
                    </div>
                </div>
            ))}
        </div>
    );
}

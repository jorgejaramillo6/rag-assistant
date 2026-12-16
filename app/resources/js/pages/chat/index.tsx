import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Bot, FileText, Loader2, Send, Square, User } from 'lucide-react';
import { useEffect, useRef, useState, type FormEvent, type KeyboardEvent, type ReactNode } from 'react';

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Chat', href: '/chat' }];

// ---------- Tipos ----------

// Una fuente = un fragmento que encontró la búsqueda híbrida
type Source = { n: number; document: string; page: number; excerpt: string };

type Message = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
    sources: Source[];
    status: 'streaming' | 'done' | 'error';
    seconds?: number;
};

// Los eventos que manda ChatController (uno por línea)
type StreamEvent =
    | { type: 'sources'; sources: Source[] }
    | { type: 'token'; text: string }
    | { type: 'done'; seconds: number }
    | { type: 'error'; message: string };

const SUGGESTIONS = [
    '¿Cuántos días de vacaciones tengo?',
    '¿Cuál es la remuneración mensual?',
    '¿Qué dice la cláusula de confidencialidad?',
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
                className="mx-0.5 inline-flex items-center rounded bg-primary/10 px-1.5 text-xs font-semibold text-primary"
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
                body: JSON.stringify({ question: text }),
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
                {/* ---------- Mensajes ---------- */}
                <div className="flex-1 overflow-y-auto p-4">
                    <div className="mx-auto flex max-w-3xl flex-col gap-6">
                        {messages.length === 0 && (
                            <div className="mt-16 flex flex-col items-center gap-4 text-center">
                                <Bot className="size-10 text-muted-foreground" />
                                <div>
                                    <h2 className="text-lg font-semibold">Pregúntale a tus documentos</h2>
                                    <p className="text-sm text-muted-foreground">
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
                                    <div className="max-w-[80%] rounded-2xl bg-primary px-4 py-2 whitespace-pre-wrap text-primary-foreground">
                                        {m.content}
                                    </div>
                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted">
                                        <User className="size-4" />
                                    </div>
                                </div>
                            ) : (
                                // Burbuja del asistente (a la izquierda) + fuentes
                                <div key={m.id} className="flex gap-3">
                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-full bg-muted">
                                        <Bot className="size-4" />
                                    </div>
                                    <div className="min-w-0 flex-1 space-y-3">
                                        <div className={cn('leading-relaxed whitespace-pre-wrap', m.status === 'error' && 'text-destructive')}>
                                            {m.content ? (
                                                renderWithCitations(m.content, m.sources)
                                            ) : (
                                                <span className="inline-flex items-center gap-2 text-muted-foreground">
                                                    <Loader2 className="size-4 animate-spin" />
                                                    Buscando en tus documentos…
                                                </span>
                                            )}
                                            {/* Cursor parpadeante mientras escribe */}
                                            {m.status === 'streaming' && m.content && (
                                                <span className="ml-0.5 inline-block h-4 w-1.5 animate-pulse bg-foreground/60 align-middle" />
                                            )}
                                        </div>

                                        {/* Fuentes: SIEMPRE visibles, aunque el modelo no cite */}
                                        {m.sources.length > 0 && (
                                            <div className="space-y-2">
                                                <p className="text-xs font-medium text-muted-foreground">Fragmentos consultados</p>
                                                <div className="grid gap-2 sm:grid-cols-2">
                                                    {m.sources.map((s) => (
                                                        <div key={s.n} className="rounded-lg border p-3 text-xs">
                                                            <div className="mb-1 flex items-center gap-2 font-medium">
                                                                <span className="rounded bg-primary/10 px-1.5 text-primary">{s.n}</span>
                                                                <FileText className="size-3.5 shrink-0" />
                                                                <span className="truncate">{s.document}</span>
                                                                <span className="ml-auto shrink-0 text-muted-foreground">pág. {s.page}</span>
                                                            </div>
                                                            <p className="line-clamp-3 text-muted-foreground">{s.excerpt}</p>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {m.seconds !== undefined && <p className="text-xs text-muted-foreground">{m.seconds} s</p>}
                                    </div>
                                </div>
                            ),
                        )}

                        <div ref={bottomRef} />
                    </div>
                </div>

                {/* ---------- Caja de texto ---------- */}
                <form onSubmit={onSubmit} className="border-t p-4">
                    <div className="mx-auto flex max-w-3xl items-end gap-2">
                        <textarea
                            value={input}
                            onChange={(e) => setInput(e.target.value)}
                            onKeyDown={onKeyDown}
                            rows={2}
                            maxLength={1000}
                            placeholder="Escribe tu pregunta…"
                            className="flex-1 resize-none rounded-md border bg-transparent px-3 py-2 text-sm shadow-xs outline-none focus-visible:ring-2 focus-visible:ring-ring"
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
                    <p className="mx-auto mt-2 max-w-3xl text-xs text-muted-foreground">
                        Enter para enviar · Shift+Enter para nueva línea · Cada pregunta es independiente (sin memoria aún)
                    </p>
                </form>
            </div>
        </AppLayout>
    );
}
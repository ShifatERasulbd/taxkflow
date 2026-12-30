import { useCallback, useEffect, useState } from 'react';
import { ClipboardCheck, ListTodo } from 'lucide-react';
import { toast } from 'sonner';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { fetchWorkUpdateStatus, giveWorkUpdate } from './api';

/** Asks the server again this often, so a new or changed Update Timing is picked up */
const POLL_MS = 60_000;
const MAX_LENGTH = 2000;

const timeOf = (iso) => (iso ? new Date(iso).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : '');

/**
 * Work updates (App\Services\WorkUpdateSchedule): when the company's Update Timing says an update is due, this
 * asks for it and stays open until it's given. Mounted once in AppLayout, so it shows over every page.
 */
export default function WorkUpdatePrompt({ userId }) {
    const [status, setStatus] = useState(null);
    const [body, setBody] = useState('');
    const [taskId, setTaskId] = useState('');
    const [error, setError] = useState('');
    const [isSaving, setIsSaving] = useState(false);

    const load = useCallback(async () => {
        try {
            setStatus(await fetchWorkUpdateStatus());
        } catch {
            // Tried again on the next poll
        }
    }, []);

    useEffect(() => {
        if (!userId) return undefined;

        load();
        const poll = window.setInterval(load, POLL_MS);
        const onVisible = () => document.visibilityState === 'visible' && load();
        document.addEventListener('visibilitychange', onVisible);

        return () => {
            window.clearInterval(poll);
            document.removeEventListener('visibilitychange', onVisible);
        };
    }, [userId, load]);

    // Ask again the moment the next update falls due (measured on the server's clock, so a wrong computer clock doesn't matter)
    useEffect(() => {
        if (!status?.required || status.due || !status.due_at) return undefined;

        const wait = new Date(status.due_at).getTime() - new Date(status.server_time).getTime();
        const timer = window.setTimeout(load, Math.max(0, wait) + 1000);

        return () => window.clearTimeout(timer);
    }, [status, load]);

    const open = Boolean(status?.required && status.due);
    const tasks = status?.tasks ?? [];

    const handleSubmit = async (event) => {
        event.preventDefault();
        if (!body.trim()) {
            setError('Write what you have worked on.');
            return;
        }

        setIsSaving(true);
        setError('');
        try {
            const next = await giveWorkUpdate({ body: body.trim(), task_id: taskId ? Number(taskId) : null });
            setStatus(next);
            setBody('');
            setTaskId('');
            toast.success('Update saved.');
        } catch (e) {
            setError(e.message || 'Could not save your update. Please try again.');
        } finally {
            setIsSaving(false);
        }
    };

    return (
        <Dialog open={open}>
            <DialogContent
                showCloseButton={false}
                // It has to be given: no closing with Escape or a click outside
                onEscapeKeyDown={(e) => e.preventDefault()}
                onInteractOutside={(e) => e.preventDefault()}
                className="rounded-2xl sm:max-w-lg"
            >
                <DialogHeader>
                    <div className="mb-1 flex h-11 w-11 items-center justify-center rounded-xl bg-violet-100 text-violet-700">
                        <ClipboardCheck className="h-5 w-5" />
                    </div>
                    <DialogTitle>Time for your update</DialogTitle>
                    <DialogDescription>
                        Your company asks for an update every {status?.interval_label}. It was due at {timeOf(status?.due_at)}
                        {status?.last_update_at ? `; your last one was at ${timeOf(status.last_update_at)}` : ''}. You can carry on once
                        it's saved.
                    </DialogDescription>
                </DialogHeader>

                <form id="work-update-form" onSubmit={handleSubmit} className="grid gap-4">
                    {tasks.length > 0 && (
                        <label className="grid gap-1.5 text-sm font-medium">
                            Task <span className="-mt-1 text-xs font-normal text-muted-foreground">Optional: the task you worked on</span>
                            <div className="relative">
                                <ListTodo className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                                <select
                                    value={taskId}
                                    onChange={(e) => setTaskId(e.target.value)}
                                    className="h-10 w-full appearance-none rounded-md border bg-background pl-10 pr-3 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                                >
                                    <option value="">No particular task</option>
                                    {tasks.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.project ? `${t.name} · ${t.project}` : t.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </label>
                    )}

                    <label className="grid gap-1.5 text-sm font-medium">
                        What have you worked on since your last update?
                        <textarea
                            value={body}
                            onChange={(e) => {
                                setBody(e.target.value);
                                if (error) setError('');
                            }}
                            rows={5}
                            maxLength={MAX_LENGTH}
                            autoFocus
                            placeholder="e.g. Finished the size chart for the new collection, now checking the product photos."
                            className="w-full resize-y rounded-md border bg-background px-3 py-2 text-sm font-normal outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        />
                        <span className="text-right text-xs font-normal text-muted-foreground">
                            {body.length}/{MAX_LENGTH}
                        </span>
                    </label>

                    {error && (
                        <p className="-mt-2 text-sm text-destructive" role="alert">
                            {error}
                        </p>
                    )}
                </form>

                <DialogFooter>
                    <Button
                        type="submit"
                        form="work-update-form"
                        disabled={isSaving}
                        className="h-10 rounded-xl bg-violet-600 px-5 text-white hover:bg-violet-700"
                    >
                        {isSaving ? 'Saving...' : 'Save update'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

import { useEffect, useMemo, useState } from 'react';
import { Check, LogOut, Mail, Pencil, UserMinus, UserPlus, X } from 'lucide-react';
import { toast } from 'sonner';

import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ScrollArea } from '@/components/ui/scroll-area';
import { Separator } from '@/components/ui/separator';
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet';
import { useAppContext } from '@/context/AppContext';
import { addParticipants, fetchContacts, removeParticipant, renameConversation } from '@/pages/Chat/api';
import ChatAvatar from './ChatAvatar';
import PeoplePicker from './PeoplePicker';

function GroupName({ conversation, onChange }) {
    const [editing, setEditing] = useState(false);
    const [name, setName] = useState(conversation.custom_name ?? '');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (!editing) setName(conversation.custom_name ?? '');
    }, [conversation.custom_name, editing]);

    const save = async () => {
        if (!name.trim()) return;
        setSaving(true);
        try {
            onChange(await renameConversation(conversation.id, name.trim()));
            setEditing(false);
        } catch (e) {
            toast.error(e.message || 'Could not rename the group.');
        } finally {
            setSaving(false);
        }
    };

    if (!editing) {
        return (
            <div className="flex items-center justify-center gap-1">
                <h3 className="truncate text-lg font-semibold">{conversation.name}</h3>
                <Button variant="ghost" size="icon" className="size-7" onClick={() => setEditing(true)} aria-label="Rename group">
                    <Pencil className="size-3.5" />
                </Button>
            </div>
        );
    }

    return (
        <form
            className="flex items-center gap-1.5"
            onSubmit={(e) => {
                e.preventDefault();
                save();
            }}
        >
            <Input value={name} onChange={(e) => setName(e.target.value)} maxLength={100} autoFocus aria-label="Group name" className="h-9" />
            <Button type="submit" size="icon" className="size-9 shrink-0 bg-violet-600 text-white hover:bg-violet-700" disabled={saving || !name.trim()} aria-label="Save name">
                <Check className="size-4" />
            </Button>
            <Button type="button" variant="ghost" size="icon" className="size-9 shrink-0" onClick={() => setEditing(false)} aria-label="Cancel">
                <X className="size-4" />
            </Button>
        </form>
    );
}

function AddPeople({ conversation, participants, onChange }) {
    const [open, setOpen] = useState(false);
    const [people, setPeople] = useState([]);
    const [loading, setLoading] = useState(false);
    const [selected, setSelected] = useState([]);
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (!open) return undefined;
        let alive = true;
        setSelected([]);
        setLoading(true);
        fetchContacts()
            .then((list) => alive && setPeople(list))
            .catch(() => alive && setPeople([]))
            .finally(() => alive && setLoading(false));
        return () => {
            alive = false;
        };
    }, [open]);

    const inGroup = useMemo(() => new Set(participants.map((p) => p.id)), [participants]);
    const available = people.filter((p) => !inGroup.has(p.id));

    const add = async () => {
        setSaving(true);
        try {
            onChange(await addParticipants(conversation.id, selected));
            setOpen(false);
            toast.success(selected.length === 1 ? 'Person added.' : `${selected.length} people added.`);
        } catch (e) {
            toast.error(e.message || 'Could not add them.');
        } finally {
            setSaving(false);
        }
    };

    if (!open) {
        return (
            <Button variant="outline" className="w-full justify-start gap-2" onClick={() => setOpen(true)}>
                <UserPlus className="size-4" /> Add people
            </Button>
        );
    }

    return (
        <div className="space-y-3 rounded-xl border p-3">
            <PeoplePicker
                people={available}
                selected={selected}
                onToggle={(p) => setSelected((prev) => (prev.includes(p.id) ? prev.filter((id) => id !== p.id) : [...prev, p.id]))}
                loading={loading}
                emptyText={people.length ? 'Everyone is in this group already.' : 'Nobody found.'}
                listClassName="max-h-48"
            />
            <div className="flex justify-end gap-2">
                <Button variant="ghost" size="sm" onClick={() => setOpen(false)} disabled={saving}>
                    Cancel
                </Button>
                <Button size="sm" className="bg-violet-600 text-white hover:bg-violet-700" onClick={add} disabled={saving || selected.length === 0}>
                    {saving ? 'Adding...' : 'Add'}
                </Button>
            </div>
        </div>
    );
}

/**
 * Chat info (shadcn Sheet): the other person in a direct chat; in a group its name, its people, taking someone out
 * (the one who made it) and leaving. Renaming and adding people need Create Groups (`canManageGroup`).
 */
export default function ChatInfoSheet({ open, onOpenChange, conversation, participants, me, canManageGroup = true, onConversationChange, onLeft }) {
    const [confirm, setConfirm] = useState(null); // { type: 'leave' } | { type: 'remove', person }
    const [busy, setBusy] = useState(false);
    const isGroup = conversation.type === 'group';
    const other = participants.find((p) => p.id !== me.id);
    const { isSuperAdmin } = useAppContext();
    // The one who made the group, or a super admin (ChatController::removeParticipant checks the same)
    const canRemovePeople = isSuperAdmin || Number(conversation.created_by) === Number(me.id);
    const onlineCount = participants.filter((p) => p.online).length;

    const runConfirm = async () => {
        setBusy(true);
        try {
            if (confirm.type === 'leave') {
                await removeParticipant(conversation.id, me.id);
                toast.success('You left the group.');
                setConfirm(null);
                onLeft(conversation.id);
                return;
            }
            onConversationChange(await removeParticipant(conversation.id, confirm.person.id));
            toast.success(`${confirm.person.name} was removed.`);
            setConfirm(null);
        } catch (e) {
            toast.error(e.message || 'Something went wrong.');
        } finally {
            setBusy(false);
        }
    };

    return (
        <>
            <Sheet open={open} onOpenChange={onOpenChange}>
                <SheetContent className="flex w-full flex-col gap-0 p-0 sm:max-w-sm">
                    <SheetHeader className="border-b">
                        <SheetTitle>{isGroup ? 'Group info' : 'Contact info'}</SheetTitle>
                        <SheetDescription className="sr-only">Details of this chat</SheetDescription>
                    </SheetHeader>

                    <ScrollArea className="min-h-0 flex-1">
                        <div className="space-y-5 p-5">
                            <div className="flex flex-col items-center gap-3 text-center">
                                <ChatAvatar name={conversation.name} id={other?.id ?? conversation.id} group={isGroup} online={!isGroup && other?.online} size="lg" />
                                {isGroup ? (
                                    <div className="w-full">
                                        {canManageGroup ? (
                                            <GroupName conversation={conversation} onChange={onConversationChange} />
                                        ) : (
                                            <h3 className="truncate text-lg font-semibold">{conversation.name}</h3>
                                        )}
                                        <p className="text-sm text-muted-foreground">
                                            {participants.length} members{onlineCount ? ` · ${onlineCount} online` : ''}
                                        </p>
                                    </div>
                                ) : (
                                    <div>
                                        <h3 className="text-lg font-semibold">{other?.name ?? conversation.name}</h3>
                                        <p className={other?.online ? 'text-sm font-medium text-emerald-600' : 'text-sm text-muted-foreground'}>
                                            {other?.online ? 'Online now' : 'Offline'}
                                        </p>
                                    </div>
                                )}
                            </div>

                            {!isGroup && other?.email && (
                                <a href={`mailto:${other.email}`} className="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-sm hover:bg-muted/60">
                                    <Mail className="size-4 text-muted-foreground" />
                                    <span className="truncate">{other.email}</span>
                                </a>
                            )}

                            {isGroup && (
                                <>
                                    <Separator />
                                    <div className="space-y-2">
                                        <p className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">Members</p>
                                        <ul className="space-y-1">
                                            {participants.map((p) => (
                                                <li key={p.id} className="flex items-center gap-3 rounded-lg px-1 py-1.5">
                                                    <ChatAvatar name={p.name} id={p.id} online={p.online} size="sm" />
                                                    <span className="min-w-0 flex-1">
                                                        <span className="block truncate text-sm font-medium">
                                                            {p.name}
                                                            {p.id === me.id && <span className="font-normal text-muted-foreground"> (you)</span>}
                                                        </span>
                                                        <span className="block truncate text-xs text-muted-foreground">
                                                            {Number(conversation.created_by) === p.id ? 'Made this group' : p.email}
                                                        </span>
                                                    </span>
                                                    {canRemovePeople && p.id !== me.id && (
                                                        <Button
                                                            variant="ghost"
                                                            size="icon"
                                                            className="size-8 text-muted-foreground hover:text-destructive"
                                                            onClick={() => setConfirm({ type: 'remove', person: p })}
                                                            aria-label={`Remove ${p.name}`}
                                                        >
                                                            <UserMinus className="size-4" />
                                                        </Button>
                                                    )}
                                                </li>
                                            ))}
                                        </ul>
                                    </div>
                                    {canManageGroup && <AddPeople conversation={conversation} participants={participants} onChange={onConversationChange} />}
                                    <Separator />
                                    <Button
                                        variant="ghost"
                                        className="w-full justify-start gap-2 text-destructive hover:bg-destructive/10 hover:text-destructive"
                                        onClick={() => setConfirm({ type: 'leave' })}
                                    >
                                        <LogOut className="size-4" /> Leave group
                                    </Button>
                                </>
                            )}
                        </div>
                    </ScrollArea>
                </SheetContent>
            </Sheet>

            <AlertDialog open={Boolean(confirm)} onOpenChange={(next) => !next && !busy && setConfirm(null)}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>{confirm?.type === 'leave' ? `Leave ${conversation.name}?` : `Remove ${confirm?.person?.name}?`}</AlertDialogTitle>
                        <AlertDialogDescription>
                            {confirm?.type === 'leave'
                                ? "You won't get its messages any more. Someone in the group can add you back."
                                : 'They will no longer see this group or its messages.'}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel disabled={busy}>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            disabled={busy}
                            onClick={(e) => {
                                e.preventDefault();
                                runConfirm();
                            }}
                        >
                            {busy ? 'Please wait...' : confirm?.type === 'leave' ? 'Leave' : 'Remove'}
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}

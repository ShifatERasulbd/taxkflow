import { useEffect, useState } from 'react';
import { MessageCircle, Users } from 'lucide-react';

import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { fetchContacts, startConversation } from '@/pages/Chat/api';
import PeoplePicker from './PeoplePicker';

/**
 * Pick one person for a direct chat, or several (and a name) for a group. `onStarted(conversation)`.
 * canDirect (Start Chats) / canGroup (Create Groups): without groups only one person can be picked; without
 * direct chats every pick makes a group.
 */
export default function NewChatDialog({ open, onOpenChange, onStarted, canDirect = true, canGroup = true }) {
    const [people, setPeople] = useState([]);
    const [loading, setLoading] = useState(false);
    const [selected, setSelected] = useState([]);
    const [name, setName] = useState('');
    const [error, setError] = useState('');
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (!open) return undefined;
        let alive = true;
        setSelected([]);
        setName('');
        setError('');
        setLoading(true);
        fetchContacts()
            .then((list) => alive && setPeople(list))
            .catch((e) => alive && setError(e.message || 'Failed to load people.'))
            .finally(() => alive && setLoading(false));
        return () => {
            alive = false;
        };
    }, [open]);

    const isGroup = canGroup && (selected.length > 1 || !canDirect);
    const toggle = (p) =>
        setSelected((prev) => {
            if (prev.includes(p.id)) return prev.filter((id) => id !== p.id);
            return canGroup ? [...prev, p.id] : [p.id];
        });

    const handleStart = async () => {
        if (selected.length === 0) return;
        if (isGroup && !name.trim()) {
            setError('Give the group a name.');
            return;
        }

        setSaving(true);
        setError('');
        try {
            const conversation = await startConversation({ user_ids: selected, ...(isGroup ? { name: name.trim() } : {}) });
            onStarted(conversation);
        } catch (e) {
            setError(e.message || 'Could not start the chat.');
        } finally {
            setSaving(false);
        }
    };

    return (
        <Dialog open={open} onOpenChange={(next) => !saving && onOpenChange(next)}>
            <DialogContent className="rounded-2xl sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>New chat</DialogTitle>
                    <DialogDescription>
                        {canDirect && canGroup
                            ? 'Pick one person to chat with, or several to start a group.'
                            : canGroup
                              ? 'Pick the people for a new group.'
                              : 'Pick the person to chat with.'}
                    </DialogDescription>
                </DialogHeader>

                <PeoplePicker
                    people={people}
                    selected={selected}
                    onToggle={toggle}
                    loading={loading}
                    emptyText={people.length ? 'Nobody matches.' : 'There is nobody else in your company yet.'}
                />

                {isGroup && (
                    <div className="space-y-1.5">
                        <Label htmlFor="group-name">Group name</Label>
                        <Input
                            id="group-name"
                            value={name}
                            onChange={(e) => {
                                setName(e.target.value);
                                if (error) setError('');
                            }}
                            placeholder="e.g. Sales team"
                            maxLength={100}
                        />
                    </div>
                )}

                {error && (
                    <p className="text-sm text-destructive" role="alert">
                        {error}
                    </p>
                )}

                <DialogFooter>
                    <Button variant="outline" onClick={() => onOpenChange(false)} disabled={saving}>
                        Cancel
                    </Button>
                    <Button
                        onClick={handleStart}
                        disabled={saving || selected.length === 0}
                        className="bg-violet-600 text-white hover:bg-violet-700"
                    >
                        {isGroup ? <Users className="size-4" /> : <MessageCircle className="size-4" />}
                        {saving ? 'Starting...' : isGroup ? `Create group (${selected.length + 1})` : 'Start chat'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

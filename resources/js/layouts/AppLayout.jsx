import { useEffect, useState } from 'react';
import { Link, Navigate, Outlet } from 'react-router-dom';
import { Bell, Mail, Search } from 'lucide-react';
import { AppSidebar } from '@/components/app-sidebar';
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar';
import useSignedOutRedirect from '@/hooks/useSignedOutRedirect';
import { useAppContext } from '@/context/AppContext';
import { ChatProvider, useChatUnread } from '@/context/ChatContext';
import { OnlineTimeProvider } from '@/context/OnlineTimeContext';
import Preloader from '@/components/Preloader';
import WorkUpdatePrompt from '@/components/workUpdates/WorkUpdatePrompt';

const initialsOf = (name = '') =>
    name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((w) => w[0]?.toUpperCase())
        .join('');

/** The header's envelope: opens Chat, with the unread count */
function MessagesButton() {
    const { unread } = useChatUnread();
    const label = unread.total ? `Messages, ${unread.total} unread` : 'Messages';

    return (
        <Link
            to="/chat"
            aria-label={label}
            title={label}
            className="relative flex h-10 w-10 items-center justify-center rounded-full border border-violet-100 bg-white text-violet-600 hover:bg-violet-50"
        >
            <Mail className="h-4 w-4" />
            {unread.total > 0 && (
                <span className="absolute -top-1 -right-1 flex h-5 min-w-5 items-center justify-center rounded-full bg-rose-500 px-1 text-[10px] font-semibold text-white ring-2 ring-[#f4f3f8]">
                    {unread.total > 99 ? '99+' : unread.total}
                </span>
            )}
        </Link>
    );
}

export default function AppLayout() {
    const { pageTitle, user, setUser, canOpen } = useAppContext();
    // Roles → Chat → Use Chat
    const canChat = Boolean(user) && canOpen('/chat');
    const [isUserLoading, setIsUserLoading] = useState(false);
    useSignedOutRedirect();

    useEffect(() => {
        let ignore = false;

        async function loadUser() {
            setIsUserLoading(true);
            try {
                const response = await fetch('/api/user', {
                    credentials: 'include',
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                if (!response.ok || ignore) {
                    return;
                }

                const payload = await response.json();
                if (!ignore) {
                    setUser(payload);
                }
            } catch {
                // Keep the task layout available if the user endpoint is temporarily unavailable.
            } finally {
                if (!ignore) {
                    setIsUserLoading(false);
                }
            }
        }

        if (!user) {
            loadUser();
        } else {
            setIsUserLoading(false);
        }

        return () => {
            ignore = true;
        };
    }, [setUser, user]);

    if (isUserLoading) {
        return <Preloader message="Loading user..." />;
    }

    // New accounts finish the second sign-up step before using the app
    if (user && !user.profile_completed_at) {
        return <Navigate to="/complete-profile" replace />;
    }

    return (
        <OnlineTimeProvider userId={user?.id}>
            {/* Only for those who can use Chat, so nobody else asks for unread counts */}
            <ChatProvider userId={canChat ? user?.id : null}>
                <SidebarProvider className="bg-[#dcdce0]">
                    <AppSidebar />
                    <SidebarInset className="gap-4 bg-transparent p-3 md:p-4">
                        {/* Top bar */}
                        <header className="relative z-30 flex h-16 shrink-0 items-center justify-between gap-3 rounded-3xl bg-[#f4f3f8] px-4 md:px-5">
                            <div className="flex min-w-0 items-center gap-3">
                                <SidebarTrigger className="md:hidden" />
                                <div className="relative hidden w-72 sm:block">
                                    <Search className="absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-violet-400" />
                                    <input
                                        type="search"
                                        placeholder={`Search ${pageTitle?.toLowerCase() || 'here'}...`}
                                        className="h-10 w-full rounded-full border border-violet-300 bg-white pl-10 pr-4 text-sm outline-none placeholder:text-violet-300 focus:border-violet-500 focus:ring-2 focus:ring-violet-200"
                                    />
                                </div>
                            </div>

                            <div className="flex items-center gap-3">
                                {canChat && <MessagesButton />}
                                <button
                                    type="button"
                                    aria-label="Notifications"
                                    className="relative flex h-10 w-10 items-center justify-center rounded-full border border-violet-100 bg-white text-violet-600 hover:bg-violet-50"
                                >
                                    <Bell className="h-4 w-4" />
                                    <span className="absolute right-2.5 top-2.5 h-2 w-2 rounded-full bg-red-500" />
                                </button>
                                {user?.name && (
                                    <div className="flex items-center gap-3">
                                        <span className="flex h-10 w-10 items-center justify-center rounded-full bg-gradient-to-br from-violet-500 to-violet-800 text-sm font-semibold text-white">
                                            {initialsOf(user.name)}
                                        </span>
                                        <div className="hidden leading-tight md:block">
                                            <p className="text-sm font-semibold text-violet-950">{user.name}</p>
                                            {user.email && <p className="text-xs text-violet-400">{user.email}</p>}
                                        </div>
                                    </div>
                                )}
                            </div>
                        </header>

                        {/* Content panel */}
                        <div className="relative z-10 flex flex-1 flex-col rounded-3xl bg-[#f4f3f8] p-4 md:p-6">
                            <Outlet />
                            <footer className="mt-auto border-t border-violet-200/60 pb-1 pt-4 text-center text-xs text-muted-foreground">
                                Task Management
                            </footer>
                        </div>
                    </SidebarInset>
                </SidebarProvider>
                {/* A work update every Update Timing interval, whatever page is open */}
                <WorkUpdatePrompt userId={user?.id} />
            </ChatProvider>
        </OnlineTimeProvider>
    );
}
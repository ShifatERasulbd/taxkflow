import { useState } from 'react';
import { BookOpen, Building2, Calculator, Calendar, ChevronsLeft, ClipboardList, Clock, Factory, ChevronsRight, ListTodo, LogOut, MessageSquare, Receipt, ShieldCheck, Sparkles, Users, UsersRound } from 'lucide-react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { BrandMark, BrandName } from '@/components/brand';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuBadge,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useAppContext } from '@/context/AppContext';
import { useChatUnread } from '@/context/ChatContext';
import { cn } from '@/lib/utils';

// Page-based access: each item shows only to users who may open it (canOpen → lib/pageAccess.js)
const taskItems = [
    { title: 'Overview', icon: Calculator, path: '/task/overview' },
    // Super admin only (SUPER_ADMIN_PAGES)
    { title: 'All Tasks', icon: ClipboardList, path: '/task/all' },
    { title: 'My Tasks', icon: BookOpen, path: '/task/my-tasks' },
    { title: 'Create Task', icon: ListTodo, path: '/task/tasks/add' },
    { title: 'Calendar', icon: Calendar, path: '/task/calendar' },
    { title: 'Projects', icon: Receipt, path: '/task/projects' },
    { title: 'Recurring Tasks', icon: Building2, path: '/task/recurring-tasks' },
];

// Roles → Chat → Use Chat: chats with the people of their own company; the badge is the unread count (ChatContext)
const chatItem = { title: 'Chat', icon: MessageSquare, path: '/chat' };

// Roles → AI Assistant: images from a description, prompts improved by the local AI, a taste it learns
const aiItem = { title: 'AI Assistant', icon: Sparkles, path: '/ai-assistant' };

const companyItems = [
    // Super admin only
    { title: 'Organization', icon: Factory, path: '/organizations' },
    { title: 'Departments', icon: Building2, path: '/departments' },
    // The company's owner, or a member with the My Team permissions (e.g. its admin)
    { title: 'My Team', icon: UsersRound, path: '/team' },
];

const adminItems = [
    { title: 'Users', icon: Users, path: '/users' },
    { title: 'Roles', icon: ShieldCheck, path: '/roles' },
    // Each company's own; read-update-timings (given on Roles), a super admin sees every company's
    { title: 'Update Timing', icon: Clock, path: '/update-timings' },
];

function GroupLabel({ children }) {
    return (
        <div className="mb-1 flex h-8 items-center px-2 text-[13px] font-semibold text-sidebar-foreground group-data-[collapsible=icon]:hidden">
            <span>{children}</span>
        </div>
    );
}

const activeItemClass = cn(
    'relative h-9 rounded-xl text-[13px] font-medium text-sidebar-foreground/80',
    'hover:bg-white/10 hover:text-white',
    'data-[active=true]:bg-white/20 data-[active=true]:font-semibold data-[active=true]:text-white',
    'data-[active=true]:before:absolute data-[active=true]:before:left-0 data-[active=true]:before:top-1.5',
    'data-[active=true]:before:bottom-1.5 data-[active=true]:before:w-[3px] data-[active=true]:before:rounded-full',
    'data-[active=true]:before:bg-white',
    '[&>svg]:size-[18px] data-[active=true]:[&>svg]:text-white',
);

function isPathActive(pathname, path) {
    return pathname === path || pathname.startsWith(`${path}/`);
}

/** `badge`: a count shown on the right (a dot on the icon while the sidebar is collapsed) */
function NavItem({ item, pathname, badge = 0 }) {
    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                asChild
                tooltip={badge ? `${item.title} (${badge} unread)` : item.title}
                isActive={isPathActive(pathname, item.path)}
                className={activeItemClass}
            >
                <Link to={item.path}>
                    <item.icon />
                    <span>{item.title}</span>
                    {badge > 0 && (
                        <span className="absolute top-1.5 left-6 hidden size-2 rounded-full bg-rose-500 ring-2 ring-[#3b0a63] group-data-[collapsible=icon]:block" />
                    )}
                </Link>
            </SidebarMenuButton>
            {badge > 0 && (
                <SidebarMenuBadge className="top-2 rounded-full bg-white px-1.5 text-[11px] font-semibold text-violet-700 peer-hover/menu-button:text-violet-700 peer-data-[active=true]/menu-button:text-violet-700">
                    {badge > 99 ? '99+' : badge}
                </SidebarMenuBadge>
            )}
        </SidebarMenuItem>
    );
}

// The TaxkFlow mark, with a light edge so it stands out on the purple sidebar
function SidebarBrandMark() {
    return (
        <span className="flex size-11 shrink-0 rounded-[28%] shadow-md shadow-black/25 ring-1 ring-white/30">
            <BrandMark className="size-full" />
        </span>
    );
}

export function AppSidebar(props) {
    const navigate = useNavigate();
    const location = useLocation();
    const { state, toggleSidebar } = useSidebar();
    const { setUser, canOpen, isSuperAdmin, user } = useAppContext();
    const { unread } = useChatUnread();
    const [isLoggingOut, setIsLoggingOut] = useState(false);
    const isCollapsed = state === 'collapsed';
    // A company's people manage only their own company's roles and update timings, so for them those sit under Your Company
    const companyRoles = !isSuperAdmin && Boolean(user?.organization_id);
    const companyOwnItems = companyRoles ? adminItems.filter((item) => item.path === '/roles' || item.path === '/update-timings') : [];
    const visibleTaskItems = taskItems.filter((item) => canOpen(item.path));
    const visibleCompanyItems = [...companyItems, ...companyOwnItems].filter((item) => canOpen(item.path));
    const visibleAdminItems = adminItems.filter((item) => !companyOwnItems.includes(item) && canOpen(item.path));

    async function handleLogout() {
        if (isLoggingOut) return;

        setIsLoggingOut(true);

        try {
            await fetch('/sanctum/csrf-cookie', {
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            await fetch('/api/logout', {
                method: 'POST',
                credentials: 'include',
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
        } finally {
            setIsLoggingOut(false);
            setUser(null);
            navigate('/login');
        }
    }

    return (
        <Sidebar
            collapsible="icon"
            variant="sidebar"
            className={cn(
                '[&_[data-sidebar=sidebar]]:relative [&_[data-sidebar=sidebar]]:overflow-hidden',
                '[&_[data-sidebar=sidebar]]:bg-[linear-gradient(180deg,#2b0757_0%,#511078_52%,#7e3ad6_100%)]',
                '[&_[data-sidebar=sidebar]]:[--sidebar-foreground:#ffffff]',
                '[&_[data-sidebar=sidebar]]:[--sidebar-accent:rgb(255_255_255_/_0.16)]',
                '[&_[data-sidebar=sidebar]]:[--sidebar-accent-foreground:#ffffff]',
                '[&_[data-sidebar=sidebar]]:[--sidebar-border:rgb(255_255_255_/_0.2)]',
                '[&_[data-sidebar=sidebar]]:border-white/20',
            )}
            {...props}
        >
            <SidebarHeader className="relative z-10 px-4 py-4 text-white">
                <div className="flex items-center gap-3">
                    <SidebarBrandMark />
                    <div className="flex min-w-0 flex-1 flex-col group-data-[collapsible=icon]:hidden">
                        <BrandName dark className="text-[17px] leading-tight" />
                        <span className="mt-0.5 text-[10px] leading-tight text-white/70">Task Management</span>
                    </div>
                    <button
                        type="button"
                        onClick={toggleSidebar}
                        aria-label={isCollapsed ? 'Expand sidebar' : 'Collapse sidebar'}
                        className="flex size-8 shrink-0 items-center justify-center rounded-full border bg-background text-violet-600 shadow-sm transition-colors hover:bg-violet-100 group-data-[collapsible=icon]:hidden"
                    >
                        {isCollapsed ? <ChevronsRight className="size-4" /> : <ChevronsLeft className="size-4" />}
                    </button>
                </div>
                {isCollapsed && (
                    <button
                        type="button"
                        onClick={toggleSidebar}
                        aria-label="Expand sidebar"
                        className="mx-auto mt-2 flex size-8 items-center justify-center rounded-full border bg-background text-violet-600 shadow-sm hover:bg-violet-100"
                    >
                        <ChevronsRight className="size-4" />
                    </button>
                )}
            </SidebarHeader>

            <SidebarContent className="relative z-10 pb-3">
               
                {visibleTaskItems.length > 0 && (
                    <SidebarGroup className="px-3 py-1">
                        <SidebarGroupContent>
                            <GroupLabel>Task Management</GroupLabel>
                            <SidebarMenu className="gap-0.5">
                                {visibleTaskItems.map((item) => (
                                    <NavItem key={item.title} item={item} pathname={location.pathname} />
                                ))}
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                )}

                {visibleCompanyItems.length > 0 && (
                    <SidebarGroup className="px-3 py-1">
                        <SidebarGroupContent>
                            <GroupLabel>Your Company</GroupLabel>
                            <SidebarMenu className="gap-0.5">
                                {visibleCompanyItems.map((item) => (
                                    <NavItem key={item.title} item={item} pathname={location.pathname} />
                                ))}
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                )}

                {visibleAdminItems.length > 0 && (
                    <SidebarGroup className="px-3 py-1">
                        <SidebarGroupContent>
                            <GroupLabel>Administration</GroupLabel>
                            <SidebarMenu className="gap-0.5">
                                {visibleAdminItems.map((item) => (
                                    <NavItem key={item.title} item={item} pathname={location.pathname} />
                                ))}
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                )}
                  {canOpen(chatItem.path) && (
                    <SidebarGroup className="px-3 py-1">
                        <SidebarGroupContent>
                            <GroupLabel>Messages</GroupLabel>
                            <SidebarMenu className="gap-0.5">
                                <NavItem item={chatItem} pathname={location.pathname} badge={unread.total} />
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                )}
                {canOpen(aiItem.path) && (
                    <SidebarGroup className="px-3 py-1">
                        <SidebarGroupContent>
                            <GroupLabel>AI Tools</GroupLabel>
                            <SidebarMenu className="gap-0.5">
                                <NavItem item={aiItem} pathname={location.pathname} />
                            </SidebarMenu>
                        </SidebarGroupContent>
                    </SidebarGroup>
                )}
            </SidebarContent>
           


            <SidebarFooter className="relative z-10 border-t border-white/20 px-3 py-2 text-white">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton
                            tooltip="Logout"
                            onClick={handleLogout}
                            disabled={isLoggingOut}
                            className="h-9 rounded-xl text-[13px] font-medium hover:bg-red-50 hover:text-red-600 [&>svg]:size-[18px]"
                        >
                            <LogOut />
                            <span>{isLoggingOut ? 'Logging out...' : 'Logout'}</span>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarFooter>
        </Sidebar>
    );
}

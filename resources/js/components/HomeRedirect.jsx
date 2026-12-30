import { ShieldAlert } from 'lucide-react';
import Redirect from '@/components/Redirect';

import Preloader from '@/components/Preloader';
import { useAppContext } from '@/context/AppContext';
import { HOME_PAGES } from '@/lib/pageAccess';

/**
 * /dashboard (where login and sign-up land): the first sidebar page this user may open (a company
 * owner with no other pages gets My Team); anyone with none sees a "no access yet" note.
 */
export default function HomeRedirect() {
    const { user, canOpen } = useAppContext();

    if (!user) {
        return <Preloader message="Loading..." fullScreen={false} />;
    }

    const home = HOME_PAGES.find((path) => canOpen(path));

    if (home) {
        return <Redirect to={home} />;
    }

    return (
        <div className="flex min-h-[60vh] items-center justify-center p-6">
            <div className="max-w-md rounded-2xl border bg-card p-8 text-center shadow-sm">
                <span className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-violet-100 text-violet-700">
                    <ShieldAlert className="h-7 w-7" />
                </span>
                <h1 className="mt-4 text-lg font-semibold">No pages yet</h1>
                <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                    Your account doesn&apos;t have access to any pages yet. Ask an administrator to give you a role.
                </p>
            </div>
        </div>
    );
}

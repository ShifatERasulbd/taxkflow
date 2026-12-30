// Recurring Tasks → side card: how recurring tasks work
import { Link } from 'react-router-dom';
import { ArrowRight, CalendarClock } from 'lucide-react';

export default function StayOnSchedule() {
    return (
        <div className="flex items-center justify-between gap-3 rounded-2xl border bg-gradient-to-br from-violet-100 via-violet-50 to-white p-5 shadow-sm">
            <div className="flex h-24 w-24 shrink-0 items-center justify-center rounded-2xl bg-violet-200/60 text-violet-500">
                <CalendarClock className="h-14 w-14" strokeWidth={1.25} />
            </div>
            <div className="flex-1">
                <h3 className="text-sm font-semibold">Stay on Schedule</h3>
                <p className="mt-1 text-xs text-muted-foreground">
                    On each repeat date a fresh copy lands on the person's My Tasks and the Calendar. Deleting a recurring task
                    keeps the copies already made.
                </p>
                <Link to="/task/my-tasks" className="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-violet-600 hover:underline">
                    Open My Tasks <ArrowRight className="h-3 w-3" />
                </Link>
            </div>
        </div>
    );
}

import { Suspense, lazy } from 'react';
import { BrowserRouter, Route, Routes } from 'react-router-dom';
import Redirect from '@/components/Redirect';
import { Toaster } from '@/components/ui/sonner';
import { AppProvider } from '@/context/AppContext';
import AppLayout from '@/layouts/AppLayout';
import Preloader from '@/components/Preloader';
import { CursorEffects } from '@/components/cursor-effects';
import RootRedirect from '@/components/RootRedirect';
import PermissionRoute from '@/components/PermissionRoute';
import HomeRedirect from '@/components/HomeRedirect';
import { RegisterForm } from '@/components/register-form';

function lazyWithRetry(importer, key) {
    return lazy(async () => {
        const storageKey = `lazy-retry:${key}`;

        try {
            const module = await importer();
            sessionStorage.removeItem(storageKey);
            return module;
        } catch (error) {
            const hasRetried = sessionStorage.getItem(storageKey) === '1';

            if (!hasRetried && error instanceof TypeError) {
                sessionStorage.setItem(storageKey, '1');
                window.location.reload();
                return new Promise(() => {});
            }

            sessionStorage.removeItem(storageKey);
            throw error;
        }
    });
}

const TaskOverview = lazyWithRetry(() => import('@/pages/Task/overview'), 'task-overview');
const MyTasks = lazyWithRetry(() => import('@/pages/Task/MyTasks'), 'my-tasks');
const AllTaskCompanies = lazyWithRetry(() => import('@/pages/Task/AllTasks/Companies'), 'all-tasks-companies');
const AllTaskCompany = lazyWithRetry(() => import('@/pages/Task/AllTasks/Company'), 'all-tasks-company');
const AllTaskUser = lazyWithRetry(() => import('@/pages/Task/AllTasks/UserTasks'), 'all-tasks-user');
const AddTask = lazyWithRetry(() => import('@/pages/Task/AddTask'), 'tasks-add');
const EditTask = lazyWithRetry(() => import('@/pages/Task/EditTask'), 'tasks-edit');
const TaskCalendar = lazyWithRetry(() => import('@/pages/Task/TaskCalendar'), 'calendar-view');
const ProjectsOverview = lazyWithRetry(() => import('@/pages/Task/Project/ProjectsOverview'), 'projects-overview');
const Projects = lazyWithRetry(() => import('@/pages/Task/Project/Projects'), 'projects-list');
const AddProject = lazyWithRetry(() => import('@/pages/Task/Project/AddProject'), 'projects-add');
const EditProject = lazyWithRetry(() => import('@/pages/Task/Project/EditProject'), 'projects-edit');
const ProjectMilestones = lazyWithRetry(() => import('@/pages/Task/Project/ProjectMilestones'), 'projects-milestones');
const RecurringTasks = lazyWithRetry(() => import('@/pages/Task/RecurringTasks'), 'recurring-tasks');
const ProjectPlanning = lazyWithRetry(() => import('@/pages/Task/ProjectPanning/ProjectPlanning'), 'project-planning');
const AddProjectTask = lazyWithRetry(() => import('@/pages/Task/ProjectPanning/AddProjectTask'), 'project-tasks-add');
const EditProjectTask = lazyWithRetry(() => import('@/pages/Task/ProjectPanning/EditProjectTask'), 'project-tasks-edit');
const CompleteProfile = lazyWithRetry(() => import('@/pages/Profile/CompleteProfile'), 'complete-profile');
const Team = lazyWithRetry(() => import('@/pages/Team/Team'), 'team');
const Chat = lazyWithRetry(() => import('@/pages/Chat/Chat'), 'chat');
const AiAssistant = lazyWithRetry(() => import('@/pages/AiAssistant/AiAssistant'), 'ai-assistant');
const Users = lazyWithRetry(() => import('@/pages/User/user'), 'users-list');
const AddUser = lazyWithRetry(() => import('@/pages/User/addUser'), 'users-add');
const EditUser = lazyWithRetry(() => import('@/pages/User/editUser'), 'users-edit');
const Roles = lazyWithRetry(() => import('@/pages/Role/roles'), 'roles-list');
const AddRole = lazyWithRetry(() => import('@/pages/Role/addRole'), 'roles-add');
const EditRole = lazyWithRetry(() => import('@/pages/Role/editRole'), 'roles-edit');
const Departments = lazyWithRetry(() => import('@/pages/Department/Departments'), 'departments-list');
const AddDepartment = lazyWithRetry(() => import('@/pages/Department/DepartmentForm'), 'departments-add');
const EditDepartment = lazyWithRetry(() => import('@/pages/Department/DepartmentEdit'), 'departments-edit');
const Organization =lazyWithRetry(()=> import ('@/pages/Organization/organization'), 'organization-list');
const AddOrganization = lazyWithRetry(()=> import('@/pages/Organization/addOrganization'), 'orgaization-add');
const EditOrganization = lazyWithRetry(()=> import('@/pages/Organization/editOrganization'), 'organization-edit');
const OrganizationDetails = lazyWithRetry(() => import('@/pages/Organization/organizationDetails'), 'organization-details');
const UpdateTimings = lazyWithRetry(() => import('@/pages/UpdateTiming/updateTimings'), 'update-timings-list');
const AddUpdateTiming = lazyWithRetry(() => import('@/pages/UpdateTiming/addUpdateTiming'), 'update-timings-add');
const EditUpdateTiming = lazyWithRetry(() => import('@/pages/UpdateTiming/editUpdateTiming'), 'update-timings-edit');
export default function App() {
    return (
        <AppProvider>
            <BrowserRouter>
                <Suspense fallback={<Preloader message="Loading..." />}>
                    <Routes>
                        {/* "/" is the website, a Blade page (resources/views/landing.blade.php), not part of this app:
                            link to it with a plain <a href="/">, so the browser loads it from the server */}
                        <Route path="/login" element={<RootRedirect />} />
                        <Route
                            path="/register"
                            element={
                                <RootRedirect>
                                    <RegisterForm />
                                </RootRedirect>
                            }
                        />
                        {/* Signed-in, but outside the layout: step 2 of sign-up */}
                        <Route path="/complete-profile" element={<CompleteProfile />} />
                        <Route element={<AppLayout />}>
                            {/* The first page this user may open (or a "no access yet" note) */}
                            <Route path="/dashboard" element={<HomeRedirect />} />
                            <Route path="/task" element={<Redirect to="/dashboard" />} />

                            {/* Page-based access: each page needs its own permission (lib/pageAccess.js) */}
                            <Route path="/task/overview" element={<PermissionRoute anyOf={['read-overview']}><TaskOverview /></PermissionRoute>} />
                            <Route path="/task/my-tasks" element={<PermissionRoute anyOf={['read-my-tasks']}><MyTasks /></PermissionRoute>} />
                            <Route path="/task/tasks/add" element={<PermissionRoute anyOf={['create-task']}><AddTask /></PermissionRoute>} />
                            {/* No permission: only the task's creator may edit it, which the API decides */}
                            <Route path="/task/tasks/:id/edit" element={<EditTask />} />
                            <Route path="/task/calendar" element={<PermissionRoute anyOf={['read-calendar']}><TaskCalendar /></PermissionRoute>} />
                            <Route element={<PermissionRoute anyOf={['read-recurring-tasks', 'read-all-recurring-tasks']} />}>
                                <Route path="/task/recurring-tasks" element={<RecurringTasks />} />
                            </Route>

                            {/* Projects (incl. each project's Planning); the forms go read-only without update-projects */}
                            <Route element={<PermissionRoute anyOf={['read-projects']} />}>
                                <Route path="/task/projects" element={<ProjectsOverview />} />
                                <Route path="/task/projects/all" element={<Projects />} />
                                <Route path="/task/projects/:id/edit" element={<EditProject />} />
                                <Route path="/task/projects/milestones" element={<ProjectMilestones />} />
                                <Route path="/projects/:id/planning" element={<ProjectPlanning />} />
                                <Route path="/projects/:id/planning/tasks/add" element={<AddProjectTask />} />
                                <Route path="/projects/:id/planning/tasks/:taskId/edit" element={<EditProjectTask />} />
                            </Route>
                            <Route path="/task/projects/add" element={<PermissionRoute anyOf={['create-projects']}><AddProject /></PermissionRoute>} />

                            {/* Super admin only; a company's own users are managed on My Team */}
                            <Route element={<PermissionRoute superAdminOnly />}>
                                {/* All Tasks: companies → a company's projects and people → one person's tasks */}
                                <Route path="/task/all" element={<AllTaskCompanies />} />
                                <Route path="/task/all/companies/:companyId" element={<AllTaskCompany />} />
                                <Route path="/task/all/users/:userId" element={<AllTaskUser />} />
                                <Route path="/organizations" element={<Organization />} />
                                <Route path="/organizations/add" element={<AddOrganization />} />
                                <Route path="/organizations/:id/edit" element={<EditOrganization />} />
                                <Route path="/organizations/:id" element={<OrganizationDetails />} />
                                {/* A worker's tasks and online time, opened from the organization's worker list */}
                                <Route path="/organizations/:id/users/:userId" element={<AllTaskUser />} />
                            </Route>

                            {/* Each company's own update timings; a super admin sees every company's */}
                            <Route path="/update-timings" element={<PermissionRoute anyOf={['read-update-timings']}><UpdateTimings /></PermissionRoute>} />
                            <Route path="/update-timings/add" element={<PermissionRoute anyOf={['create-update-timings']}><AddUpdateTiming /></PermissionRoute>} />
                            <Route path="/update-timings/:id/edit" element={<PermissionRoute anyOf={['update-update-timings']}><EditUpdateTiming /></PermissionRoute>} />

                            <Route path="/departments" element={<PermissionRoute anyOf={['read-departments']}><Departments /></PermissionRoute>} />
                            <Route path="/departments/add" element={<PermissionRoute anyOf={['create-departments']}><AddDepartment /></PermissionRoute>} />
                            <Route path="/departments/:id/edit" element={<PermissionRoute anyOf={['update-departments']}><EditDepartment /></PermissionRoute>} />

                            {/* Chat (Roles → Chat → Use Chat), with the people of their own company (ChatService::contacts) */}
                            <Route element={<PermissionRoute anyOf={['read-chat']} />}>
                                <Route path="/chat" element={<Chat />} />
                                <Route path="/chat/:conversationId" element={<Chat />} />
                            </Route>

                            {/* AI Assistant (Roles → AI Assistant): built-in, rule-based TaxkFlow help chat */}
                            <Route path="/ai-assistant" element={<PermissionRoute anyOf={['read-ai-assistant']}><AiAssistant /></PermissionRoute>} />

                            {/* A company's owner, or a member with the My Team permissions; the page redirects anyone else */}
                            <Route path="/team" element={<Team />} />
                            {/* A member's tasks and online time (the All Tasks person page, limited to their own company) */}
                            <Route path="/team/:userId" element={<AllTaskUser source="team" />} />

                            <Route path="/users" element={<PermissionRoute anyOf={['read-users']}><Users /></PermissionRoute>} />
                            <Route path="/users/add" element={<PermissionRoute anyOf={['create-users']}><AddUser /></PermissionRoute>} />
                            <Route path="/users/:id/edit" element={<PermissionRoute anyOf={['update-users']}><EditUser /></PermissionRoute>} />
                            <Route path="/roles" element={<PermissionRoute anyOf={['read-roles']}><Roles /></PermissionRoute>} />
                            <Route path="/roles/add" element={<PermissionRoute anyOf={['create-roles']}><AddRole /></PermissionRoute>} />
                            <Route path="/roles/:id/edit" element={<PermissionRoute anyOf={['update-roles']}><EditRole /></PermissionRoute>} />
                        </Route>
                    </Routes>
                </Suspense>
            </BrowserRouter>
            <Toaster position="top-right" richColors />
            <CursorEffects />
        </AppProvider>
    );
}

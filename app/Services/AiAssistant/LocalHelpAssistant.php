<?php

namespace App\Services\AiAssistant;

use Illuminate\Support\Str;

/**
 * A deterministic, in-process help responder. It does not call an AI model or an external service.
 */
final class LocalHelpAssistant
{
    public function reply(string $message): string
    {
        $text = Str::lower(trim($message));

        if (preg_match('/^(hi|hello|hey|good morning|good afternoon|good evening)[!. ]*$/u', $text)) {
            return "Hi! I'm the built-in TaxkFlow help assistant. I use local rules, not an AI model or an outside service. Ask me about tasks, projects, the calendar, your team, roles, or chat.";
        }

        if (preg_match('/^(?:help|what can you do\??|how do you work\??)[!. ]*$/u', $text)) {
            return "I can answer common questions about using TaxkFlow: creating and finding tasks, projects, the calendar, team access, roles, and chat. I use fixed local rules, so I can't answer general knowledge questions or take actions for you.";
        }

        if (preg_match('/\b(?:create|add|new|make)\b.*\btask\b|\btask\b.*\b(?:create|add|new)\b/u', $text)) {
            return "To create a task, open Create Task from the sidebar, fill in its details, and save it. If you don't see Create Task, your role may not have permission.";
        }

        if (preg_match('/\b(?:my tasks|assigned tasks|task list|find.*tasks|see.*tasks)\b/u', $text)) {
            return "Open My Tasks in the sidebar to see tasks assigned to you. You can update a task's status there. For tasks you created or manage, use Overview or Projects, depending on where the task belongs.";
        }

        if (preg_match('/\b(?:calendar|due date|deadline|schedule)\b/u', $text)) {
            return "Open Calendar from the sidebar to review scheduled work and due dates. Recurring schedules are managed from Recurring Tasks.";
        }

        if (preg_match('/\b(?:project|projects)\b/u', $text)) {
            return "Open Projects from the sidebar to find project work. Select a project to view its tasks and progress. If Projects is missing, ask your administrator about your role access.";
        }

        if (preg_match('/\b(?:team|coworker|colleague|member|members)\b/u', $text)) {
            return "Open My Team to view your company's team. What you can see or change depends on your role and permissions.";
        }

        if (preg_match('/\b(?:role|roles|permission|permissions|access)\b/u', $text)) {
            return "Roles control which pages and actions a person can use. An administrator can review and change them under Roles. If a page is missing, ask your administrator to check your access.";
        }

        if (preg_match('/\b(?:chat|message|messages)\b/u', $text)) {
            return "Open Chat from the sidebar to message people in your company. If you can't access it, ask your administrator to check your chat permission.";
        }

        if (preg_match('/\b(?:overview|dashboard|summary)\b/u', $text)) {
            return "Open Overview from the sidebar for a summary of task work available to your account.";
        }

        if (preg_match('/\b(?:recurring|repeat|repeating)\b/u', $text)) {
            return "Open Recurring Tasks from the sidebar to review repeating work. Access depends on your role.";
        }

        if (preg_match('/\b(?:thank you|thanks|thx)\b/u', $text)) {
            return "You're welcome! I can help with common TaxkFlow questions whenever you need.";
        }

        return "I don't have a local help rule for that yet. I can help with creating or finding tasks, projects, the calendar, recurring tasks, team access, roles, and chat. Try asking about one of those.";
    }
}

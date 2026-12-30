import { ExternalLink, Paperclip } from "lucide-react";
import { fileSize } from "@/components/chat/format";

/** A finished task's files and links as small chips; nothing when it has none. Clicks don't reach the card / row underneath. */
export default function AttachmentList({ attachments = [], className = "" }) {
  if (!attachments.length) return null;
  return (
    <div className={`flex min-w-0 flex-wrap gap-1.5 ${className}`}>
      {attachments.map((a) => {
        const Icon = a.type === "link" ? ExternalLink : Paperclip;
        return (
          <a key={a.id} href={a.url} target="_blank" rel="noopener noreferrer" draggable={false} onClick={(e) => e.stopPropagation()}
            title={[a.name, a.size != null && fileSize(a.size), a.user && `added by ${a.user.name}`].filter(Boolean).join(" · ")}
            className="inline-flex max-w-full items-center gap-1 rounded-full border border-slate-200 bg-slate-50 px-2 py-0.5 text-[11px] font-medium text-slate-600 hover:border-indigo-200 hover:bg-indigo-50 hover:text-indigo-700">
            <Icon size={11} className="shrink-0" />
            <span className="max-w-44 truncate">{a.name}</span>
          </a>
        );
      })}
    </div>
  );
}

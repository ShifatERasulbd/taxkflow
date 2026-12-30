import { useEffect, useRef, useState } from "react";
import { ExternalLink, FileText, Link2, Loader2, Trash2, Upload } from "lucide-react";
import { toast } from "sonner";
import { ATTACHMENT_EXTENSIONS, extensionOf, fileSize } from "@/components/chat/format";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { addTaskFile, addTaskLink, removeTaskAttachment } from "@/pages/Task/Project/api";

/** Same as TaskAttachment::MAX_KB */
const MAX_BYTES = 10 * 1024 * 1024;
const field = "w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-700 focus:border-indigo-300 focus:outline-none focus:ring-2 focus:ring-indigo-100";

const problemWith = (file) => {
  if (file.size > MAX_BYTES) return `${file.name} is ${fileSize(file.size)}. Each file can be at most 10 MB.`;
  if (!ATTACHMENT_EXTENSIONS.includes(extensionOf(file.name))) return `${file.name}: this kind of file can't be added.`;
  return "";
};

/**
 * Files and links on a finished task or sub-task (`task`; null = closed). Opens by itself when a task is completed on
 * My Tasks, and from its card afterwards. Everything is saved as it is added; `onAdded(taskId, attachment)` and
 * `onRemoved(taskId, attachmentId)` keep the page's task up to date.
 */
export default function AttachmentsDialog({ task, onClose, onAdded, onRemoved }) {
  const [url, setUrl] = useState("");
  const [name, setName] = useState("");
  const [busy, setBusy] = useState(""); // what is being saved, or ""
  const [removing, setRemoving] = useState(null);
  const [errors, setErrors] = useState([]);
  const [over, setOver] = useState(false);
  const input = useRef(null);
  const attachments = task?.attachments ?? [];
  const taskId = task?.id;

  useEffect(() => {
    setUrl("");
    setName("");
    setErrors([]);
  }, [taskId]);

  const addFiles = async (list) => {
    if (busy) return;
    const problems = [];
    // One at a time, so a file that fails doesn't take the others with it
    for (const file of [...list]) {
      const problem = problemWith(file);
      if (problem) {
        problems.push(problem);
        continue;
      }
      setBusy(`Uploading ${file.name}…`);
      try {
        onAdded(taskId, await addTaskFile(taskId, file));
      } catch (e) {
        problems.push(`${file.name}: ${e.message}`);
      }
    }
    setBusy("");
    setErrors(problems);
  };

  /** Returns whether there is nothing left to save */
  const addLink = async () => {
    const typed = url.trim();
    if (!typed) return true;
    setBusy("Adding the link…");
    setErrors([]);
    try {
      onAdded(taskId, await addTaskLink(taskId, /^[a-z][a-z\d+.-]*:/i.test(typed) ? typed : `https://${typed}`, name.trim()));
      setUrl("");
      setName("");
      return true;
    } catch (e) {
      setErrors([e.message]);
      return false;
    } finally {
      setBusy("");
    }
  };

  const remove = async (a) => {
    setRemoving(a.id);
    try {
      await removeTaskAttachment(a.id);
      onRemoved(taskId, a.id);
    } catch (e) {
      toast.error(e.message || "Failed to remove it.");
    } finally {
      setRemoving(null);
    }
  };

  return (
    <Dialog open={Boolean(task)} onOpenChange={(open) => !open && !busy && onClose()}>
      <DialogContent className="max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Add files or links</DialogTitle>
          <DialogDescription className="break-words">
            “{task?.name}” is completed. Add the finished work if there is any.
          </DialogDescription>
        </DialogHeader>

        <button type="button" disabled={Boolean(busy)} onClick={() => input.current?.click()}
          onDragOver={(e) => { e.preventDefault(); setOver(true); }}
          onDragLeave={() => setOver(false)}
          onDrop={(e) => { e.preventDefault(); setOver(false); addFiles(e.dataTransfer.files); }}
          className={`flex w-full flex-col items-center gap-1 rounded-xl border-2 border-dashed px-4 py-6 text-sm transition disabled:opacity-60 ${
            over ? "border-indigo-400 bg-indigo-50" : "border-slate-200 hover:border-indigo-300 hover:bg-slate-50"}`}>
          <Upload size={20} className="text-indigo-500" />
          <span className="font-semibold text-slate-700">Choose files or drop them here</span>
          <span className="text-xs text-slate-400">Up to 10 MB each</span>
        </button>
        <input ref={input} type="file" multiple hidden aria-label="Files" accept={ATTACHMENT_EXTENSIONS.map((x) => `.${x}`).join(",")}
          onChange={(e) => {
            addFiles(e.target.files);
            e.target.value = ""; // the same file can be chosen again
          }} />

        <form className="space-y-2" onSubmit={(e) => { e.preventDefault(); addLink(); }}>
          <div className="flex gap-2">
            <input value={url} onChange={(e) => setUrl(e.target.value)} maxLength={2048} placeholder="Paste a link" aria-label="Link" className={field} />
            <button type="submit" disabled={!url.trim() || Boolean(busy)}
              className="inline-flex shrink-0 items-center gap-1.5 rounded-lg border border-indigo-100 px-4 py-2 text-sm font-semibold text-indigo-700 hover:bg-indigo-50 disabled:opacity-50">
              <Link2 size={14} /> Add link
            </button>
          </div>
          {url.trim() && (
            <input value={name} onChange={(e) => setName(e.target.value)} maxLength={255} placeholder="Name for the link (optional)"
              aria-label="Name for the link" className={field} />
          )}
        </form>

        {busy && <p role="status" className="flex items-center gap-2 text-sm text-slate-500"><Loader2 size={14} className="shrink-0 animate-spin" /> <span className="min-w-0 truncate">{busy}</span></p>}
        {errors.length > 0 && (
          <ul role="alert" className="space-y-1 break-words text-sm text-rose-600">{errors.map((e, i) => <li key={i}>{e}</li>)}</ul>
        )}

        {attachments.length > 0 && (
          <ul className="min-w-0 divide-y divide-slate-100 rounded-xl border border-slate-100">
            {attachments.map((a) => {
              const Icon = a.type === "link" ? ExternalLink : FileText;
              return (
                <li key={a.id} className="flex items-center gap-2 px-3 py-2">
                  <Icon size={15} className="shrink-0 text-indigo-500" />
                  <a href={a.url} target="_blank" rel="noopener noreferrer" className="min-w-0 flex-1 truncate text-sm font-medium text-slate-700 hover:text-indigo-700 hover:underline">
                    {a.name}
                  </a>
                  {a.size != null && <span className="shrink-0 text-xs text-slate-400">{fileSize(a.size)}</span>}
                  {a.can_remove && (
                    <button type="button" onClick={() => remove(a)} disabled={removing === a.id} title="Remove" aria-label={`Remove ${a.name}`}
                      className="shrink-0 rounded-md p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 disabled:opacity-50">
                      <Trash2 size={14} />
                    </button>
                  )}
                </li>
              );
            })}
          </ul>
        )}

        <DialogFooter>
          {/* A link typed but not added yet is saved too */}
          <button type="button" disabled={Boolean(busy)} onClick={async () => (await addLink()) && onClose()}
            className="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700 disabled:opacity-50">
            {attachments.length || url.trim() ? "Done" : "Skip"}
          </button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

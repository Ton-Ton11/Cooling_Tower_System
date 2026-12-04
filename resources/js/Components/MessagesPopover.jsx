import { useMemo, useState } from "react";
import { Mail, Plus, Search, Send, Trash2, X } from "lucide-react";
import { getInitials } from "../utils/superAdmin";

const ROLE_SUBTITLES = {
    1: "Coordinate with your staff and department heads.",
    2: "Coordinate with your staff and field team.",
    3: "Share booking and schedule updates with the team.",
    4: "Coordinate tool requests and equipment updates.",
    5: "View team updates and message your coordinators.",
    7: "Send job updates and reminders to your technicians.",
};

function SenderAvatar({ name, avatarUrl }) {
    const [imgError, setImgError] = useState(false);

    if (avatarUrl && !imgError) {
        return (
            <img
                src={avatarUrl}
                alt={name || "Staff"}
                onError={() => setImgError(true)}
                className="w-10 h-10 rounded-full object-cover border border-slate-200 flex-shrink-0"
            />
        );
    }

    return (
        <div className="w-10 h-10 rounded-full bg-[#10213F] text-white flex items-center justify-center text-xs font-bold flex-shrink-0">
            {getInitials(name || "Staff")}
        </div>
    );
}

export default function MessagesPopover({
    roleId,
    messages = [],
    staffRecipients = [],
    composing = false,
    setComposing,
    sendingMsg = false,
    clearingMessages = false,
    msgForm,
    setMsgForm,
    onSendMessage,
    onClearMessages,
}) {
    const [searchQuery, setSearchQuery] = useState("");
    const [activeTab, setActiveTab] = useState("all");

    const subtitle =
        ROLE_SUBTITLES[Number(roleId)] ||
        "Coordinate with your team members.";

    const filteredMessages = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return messages.filter((m) => {
            if (activeTab === "unread" && !m.unread) return false;
            if (activeTab === "sent" && !m.is_mine) return false;
            if (q) {
                const hay = `${m.sender_name || ""} ${m.subject || ""} ${m.body || ""} ${m.recipient_name || ""}`.toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });
    }, [messages, activeTab, searchQuery]);

    const unreadCount = useMemo(
        () => messages.filter((m) => m.unread).length,
        [messages],
    );

    return (
        <div className="fixed left-3 right-3 top-14 sm:left-auto sm:absolute sm:right-0 sm:top-12 sm:w-[420px] bg-white rounded-xl shadow-xl border border-slate-200 overflow-hidden z-50">
            {/* Header */}
            <div className="bg-[#10213F] text-white px-4 pt-4 pb-3">
                <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0 flex items-center gap-2">
                        <h3 className="text-sm font-bold tracking-tight">
                            Team Messages
                        </h3>
                        {unreadCount > 0 && (
                            <span className="px-2 py-0.5 rounded-full bg-blue-500/25 border border-blue-300/30 text-[10px] font-semibold text-blue-100">
                                {unreadCount} unread
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-1.5 flex-shrink-0">
                        {!composing && messages.length > 0 && (
                            <button
                                type="button"
                                disabled={clearingMessages}
                                onClick={onClearMessages}
                                title="Clear all messages from your inbox"
                                className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-rose-500/80 text-white text-[11px] font-semibold transition disabled:opacity-50"
                            >
                                <Trash2 size={12} />
                                <span>{clearingMessages ? "Clearing..." : "Clear"}</span>
                            </button>
                        )}
                        <button
                            type="button"
                            onClick={() => setComposing(!composing)}
                            className="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white text-[11px] font-semibold transition"
                        >
                            {!composing && <Plus size={13} />}
                            <span>{composing ? "Back to Inbox" : "New Message"}</span>
                        </button>
                    </div>
                </div>

                {!composing && (
                    <div className="mt-3 relative">
                        <Search
                            size={13}
                            className="absolute left-2.5 top-1/2 -translate-y-1/2 text-blue-200/70"
                        />
                        <input
                            type="text"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Search sender, subject, or message..."
                            className="w-full pl-8 pr-7 py-1.5 rounded-lg bg-white/10 border border-white/15 text-xs text-white placeholder-blue-200/70 focus:outline-none focus:bg-white/15 focus:border-blue-300/50"
                        />
                        {searchQuery && (
                            <button
                                type="button"
                                onClick={() => setSearchQuery("")}
                                className="absolute right-2 top-1/2 -translate-y-1/2 text-blue-200/70 hover:text-white"
                            >
                                <X size={12} />
                            </button>
                        )}
                    </div>
                )}
            </div>

            {!composing && (
                <div className="px-3 py-2 bg-slate-50 border-b border-slate-200 flex items-center gap-1">
                    {[
                        { id: "all", label: "All" },
                        { id: "unread", label: "Unread" },
                        { id: "sent", label: "Sent" },
                    ].map((tab) => (
                        <button
                            key={tab.id}
                            type="button"
                            onClick={() => setActiveTab(tab.id)}
                            className={`px-2.5 py-1 rounded-md text-[11px] font-semibold transition ${
                                activeTab === tab.id
                                    ? "bg-[#10213F] text-white"
                                    : "text-slate-600 hover:bg-slate-200/70"
                            }`}
                        >
                            {tab.label}
                        </button>
                    ))}
                </div>
            )}

            {composing ? (
                <form onSubmit={onSendMessage} className="p-4 space-y-3 bg-slate-50 text-xs">
                    <div>
                        <label className="block font-semibold text-slate-700 mb-1">
                            Send To
                        </label>
                        <select
                            value={msgForm.recipient_id}
                            onChange={(e) =>
                                setMsgForm({ ...msgForm, recipient_id: e.target.value })
                            }
                            className="w-full rounded-lg border border-slate-300 text-xs py-2 px-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
                        >
                            <option value="">Everyone on the Team</option>
                            {staffRecipients.map((r) => (
                                <option key={r.user_id} value={r.user_id}>
                                    {r.name} ({r.role})
                                </option>
                            ))}
                        </select>
                    </div>
                    <div>
                        <label className="block font-semibold text-slate-700 mb-1">
                            Subject
                        </label>
                        <input
                            type="text"
                            placeholder="e.g. Schedule Update or Tool Request"
                            value={msgForm.subject}
                            onChange={(e) =>
                                setMsgForm({ ...msgForm, subject: e.target.value })
                            }
                            className="w-full rounded-lg border border-slate-300 text-xs py-2 px-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
                        />
                    </div>
                    <div>
                        <label className="block font-semibold text-slate-700 mb-1">
                            Message
                        </label>
                        <textarea
                            rows={3}
                            required
                            placeholder="Write a clear message for your team..."
                            value={msgForm.body}
                            onChange={(e) =>
                                setMsgForm({ ...msgForm, body: e.target.value })
                            }
                            className="w-full rounded-lg border border-slate-300 text-xs py-2 px-3 bg-white focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-500"
                        />
                    </div>
                    <div className="flex justify-end gap-2 pt-1">
                        <button
                            type="button"
                            onClick={() => setComposing(false)}
                            className="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-600 font-semibold hover:bg-slate-100 transition"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={sendingMsg}
                            className="px-4 py-1.5 rounded-lg bg-[#10213F] hover:bg-[#1a3360] text-white font-semibold inline-flex items-center gap-1.5 transition disabled:opacity-50"
                        >
                            <Send size={13} />
                            <span>{sendingMsg ? "Sending..." : "Send Message"}</span>
                        </button>
                    </div>
                </form>
            ) : (
                <div className="max-h-[380px] overflow-y-auto divide-y divide-slate-100 bg-white">
                    {filteredMessages.length === 0 ? (
                        <div className="py-12 px-6 text-center">
                            <div className="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                <Mail size={22} />
                            </div>
                            <p className="text-sm font-semibold text-slate-800">
                                No messages to show
                            </p>
                            <p className="text-xs text-slate-500 mt-1">
                                Click New Message to send a note to your team.
                            </p>
                        </div>
                    ) : (
                        filteredMessages.map((m) => (
                            <div
                                key={m.message_id}
                                className={`px-4 py-3 flex items-start gap-3 transition ${
                                    m.unread
                                        ? "bg-blue-50/35 hover:bg-blue-50/70"
                                        : "bg-white hover:bg-slate-50"
                                }`}
                            >
                                <SenderAvatar
                                    name={m.sender_name}
                                    avatarUrl={m.sender_avatar_url}
                                />

                                <div className="flex-1 min-w-0">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="text-xs font-bold text-slate-900 truncate">
                                            {m.sender_name}
                                            <span className="font-normal text-slate-400">
                                                {" "}
                                                · {m.sender_role}
                                            </span>
                                        </p>
                                        <span className="text-[10px] text-slate-400 shrink-0">
                                            {m.time_ago}
                                        </span>
                                    </div>

                                    <p className="text-xs font-semibold text-[#10213F] mt-0.5 truncate">
                                        {m.subject}
                                        <span className="font-normal text-slate-400">
                                            {" "}
                                            → {m.recipient_name === "All Employees" ? "Everyone" : m.recipient_name}
                                        </span>
                                    </p>

                                    <p className="text-xs text-slate-600 leading-relaxed mt-0.5">
                                        {m.body}
                                    </p>
                                </div>

                                {m.unread && (
                                    <span
                                        title="Unread"
                                        className="w-2 h-2 rounded-full bg-blue-600 flex-shrink-0 mt-1.5"
                                    />
                                )}
                            </div>
                        ))
                    )}
                </div>
            )}
        </div>
    );
}

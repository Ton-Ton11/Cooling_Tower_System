import { useCallback, useEffect, useMemo, useState } from "react";
import { RefreshCw, Package, ArrowRight, CheckCircle2, AlertTriangle, Calendar, ShieldAlert } from "lucide-react";
import Modal from "../../Components/Modal";
import StatusBadge from "../../Components/StatusBadge";
import ReceiptActionButton from "../../Components/ReceiptActionButton";
import {
    CUSTOMER_ENDPOINTS,
    extractErrorMessage,
    formatCurrency,
    formatDateTime,
    formatStorageUrl,
} from "../../utils/superAdmin";

const FULFILLMENT_LABELS = {
    pickup: "Pick Up",
    delivery: "Deliver",
    delivery_installation: "Deliver & Install",
};

const FILTER_TABS = [
    { id: "all", label: "All" },
    { id: "pending_review", label: "Pending Review" },
    { id: "action_needed", label: "Action Needed" },
    { id: "in_progress", label: "In Progress" },
    { id: "completed", label: "Completed" },
];

export default function MyOrders({ addToast, currentUser, onNavigate, onDataChanged }) {
    const [orders, setOrders] = useState([]);
    const [loading, setLoading] = useState(true);
    const [refreshing, setRefreshing] = useState(false);
    const [activeTab, setActiveTab] = useState("all");

    // Step 4 Fulfillment draft per order
    const [fulfillmentDrafts, setFulfillmentDrafts] = useState({});
    const [submittingFulfillmentId, setSubmittingFulfillmentId] = useState(null);

    // Warranty Waiver Confirmation Modal for Pick Up / Deliver
    const [waiverOrder, setWaiverOrder] = useState(null);
    const [waiverChoice, setWaiverChoice] = useState(null);
    const [waiverChecked, setWaiverChecked] = useState(false);

    // Resubmit Rejected Down Payment Modal
    const [resubmitOrder, setResubmitOrder] = useState(null);
    const [resubmitForm, setResubmitForm] = useState({
        payment_method: "GCash",
        down_payment_amount: "",
        reference_number: "",
        sender_name: "",
        receipt_image: null,
    });
    const [resubmittingDp, setResubmittingDp] = useState(false);

    const fetchOrders = useCallback(
        async (isSilent = false) => {
            if (isSilent) setRefreshing(true);
            else setLoading(true);
            try {
                const { data } = await window.axios.get(CUSTOMER_ENDPOINTS.unitOrders);
                setOrders(Array.isArray(data?.data) ? data.data : []);
            } catch (error) {
                addToast?.(extractErrorMessage(error, "Unable to load your orders."), "error");
            } finally {
                setLoading(false);
                setRefreshing(false);
            }
        },
        [addToast]
    );

    useEffect(() => {
        fetchOrders(false);
    }, [fetchOrders]);

    const counts = useMemo(() => {
        return {
            all: orders.length,
            pending_review: orders.filter((o) => o.order_status === "Pending Down Payment Review").length,
            action_needed: orders.filter((o) =>
                ["Pending Fulfillment Selection", "Down Payment Rejected"].includes(o.order_status)
            ).length,
            in_progress: orders.filter((o) =>
                [
                    "Awaiting Pickup",
                    "Awaiting Delivery",
                    "Awaiting Installation Schedule",
                    "Installation Scheduled",
                ].includes(o.order_status)
            ).length,
            completed: orders.filter((o) => o.order_status === "Completed").length,
        };
    }, [orders]);

    const filteredOrders = useMemo(() => {
        if (activeTab === "all") return orders;
        if (activeTab === "pending_review") {
            return orders.filter((o) => o.order_status === "Pending Down Payment Review");
        }
        if (activeTab === "action_needed") {
            return orders.filter((o) =>
                ["Pending Fulfillment Selection", "Down Payment Rejected"].includes(o.order_status)
            );
        }
        if (activeTab === "in_progress") {
            return orders.filter((o) =>
                [
                    "Awaiting Pickup",
                    "Awaiting Delivery",
                    "Awaiting Installation Schedule",
                    "Installation Scheduled",
                ].includes(o.order_status)
            );
        }
        if (activeTab === "completed") {
            return orders.filter((o) => o.order_status === "Completed");
        }
        return orders;
    }, [orders, activeTab]);

    const getOrderDraft = (ord) => {
        const current = fulfillmentDrafts[ord.order_id] || {};
        return {
            choice: current.choice || "delivery_installation",
            delivery_address:
                current.delivery_address !== undefined
                    ? current.delivery_address
                    : ord.delivery_address || currentUser?.address || "",
            contact_number:
                current.contact_number !== undefined
                    ? current.contact_number
                    : ord.contact_number || currentUser?.contact_number || "",
        };
    };

    const updateOrderDraft = (orderId, patch) => {
        setFulfillmentDrafts((prev) => ({
            ...prev,
            [orderId]: {
                ...(prev[orderId] || {}),
                ...patch,
            },
        }));
    };

    const submitFulfillmentChoice = async (ord, choice, warrantyWaiver = false) => {
        if (!ord || submittingFulfillmentId) return;
        const draft = getOrderDraft(ord);
        setSubmittingFulfillmentId(ord.order_id);
        try {
            const { data } = await window.axios.post(
                CUSTOMER_ENDPOINTS.selectUnitOrderFulfillment(ord.order_id),
                {
                    fulfillment_type: choice,
                    warranty_waiver_acknowledged: warrantyWaiver,
                    delivery_address: choice !== "pickup" ? draft.delivery_address : null,
                    contact_number: draft.contact_number || null,
                }
            );
            addToast?.(data?.message || "Fulfillment preference saved.", "success");
            setWaiverOrder(null);
            setWaiverChoice(null);
            setWaiverChecked(false);
            onDataChanged?.();
            await fetchOrders(true);
        } catch (error) {
            addToast?.(extractErrorMessage(error, "Unable to save fulfillment choice."), "error");
        } finally {
            setSubmittingFulfillmentId(null);
        }
    };

    const handleConfirmFulfillmentClick = (ord) => {
        const draft = getOrderDraft(ord);
        if (draft.choice === "pickup" || draft.choice === "delivery") {
            setWaiverOrder(ord);
            setWaiverChoice(draft.choice);
            setWaiverChecked(false);
            return;
        }
        submitFulfillmentChoice(ord, "delivery_installation", false);
    };

    const openResubmitDpModal = (ord) => {
        setResubmitOrder(ord);
        setResubmitForm({
            payment_method: ord.payment_method || "GCash",
            down_payment_amount: String(ord.down_payment_amount || ""),
            reference_number: ord.reference_number || "",
            sender_name: ord.sender_name || currentUser?.name || "",
            receipt_image: null,
        });
    };

    const handleResubmitDownPayment = async (e) => {
        e?.preventDefault?.();
        if (!resubmitOrder || resubmittingDp) return;
        if (
            ["GCash", "Bank Transfer"].includes(resubmitForm.payment_method) &&
            resubmitForm.reference_number.trim().length < 4
        ) {
            addToast?.("Enter a valid reference number (min 4 characters).", "error");
            return;
        }
        setResubmittingDp(true);
        try {
            const fd = new FormData();
            fd.append("payment_method", resubmitForm.payment_method);
            if (resubmitForm.down_payment_amount) {
                fd.append("down_payment_amount", String(resubmitForm.down_payment_amount));
            }
            if (resubmitForm.reference_number.trim()) {
                fd.append("reference_number", resubmitForm.reference_number.trim());
            }
            if (resubmitForm.sender_name.trim()) {
                fd.append("sender_name", resubmitForm.sender_name.trim());
            }
            if (resubmitForm.receipt_image) {
                fd.append("receipt_image", resubmitForm.receipt_image);
            }
            const { data } = await window.axios.post(
                CUSTOMER_ENDPOINTS.resubmitUnitOrderDownPayment(resubmitOrder.order_id),
                fd,
                { headers: { "Content-Type": "multipart/form-data" } }
            );
            addToast?.(data?.message || "Down payment resubmitted for review.", "success");
            setResubmitOrder(null);
            onDataChanged?.();
            await fetchOrders(true);
        } catch (error) {
            addToast?.(extractErrorMessage(error, "Unable to resubmit down payment."), "error");
        } finally {
            setResubmittingDp(false);
        }
    };

    return (
        <div className="max-w-6xl mx-auto space-y-5">
            {/* Compact Header */}
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h1 className="text-xl font-extrabold text-[#10213F] m-0">My Orders</h1>
                    <p className="text-xs text-slate-500 mt-0.5">
                        Track AC unit down payments, fulfillment choices, and installation schedules.
                    </p>
                </div>
                <button
                    type="button"
                    disabled={refreshing}
                    onClick={() => fetchOrders(true)}
                    className="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 self-start sm:self-auto cursor-pointer"
                >
                    <RefreshCw size={13} className={refreshing ? "animate-spin" : ""} />
                    <span>{refreshing ? "Refreshing..." : "Refresh"}</span>
                </button>
            </div>

            {/* Filter Pills */}
            <div className="flex items-center gap-1.5 flex-wrap">
                {FILTER_TABS.map((t) => {
                    const active = activeTab === t.id;
                    const count = counts[t.id] ?? 0;
                    const highlightAction = t.id === "action_needed" && count > 0 && !active;
                    return (
                        <button
                            key={t.id}
                            type="button"
                            onClick={() => setActiveTab(t.id)}
                            className={`px-3 py-1.5 rounded-xl text-xs font-bold border transition cursor-pointer inline-flex items-center gap-1.5 ${
                                active
                                    ? "bg-[#10213F] text-white border-[#10213F]"
                                    : highlightAction
                                    ? "bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100"
                                    : "bg-white text-slate-600 border-slate-200 hover:bg-slate-50"
                            }`}
                        >
                            <span>{t.label}</span>
                            <span
                                className={`px-1.5 py-0.2 rounded-full text-[10px] font-extrabold ${
                                    active
                                        ? "bg-white/20 text-white"
                                        : highlightAction
                                        ? "bg-amber-600 text-white"
                                        : "bg-slate-100 text-slate-600"
                                }`}
                            >
                                {count}
                            </span>
                        </button>
                    );
                })}
            </div>

            {/* Orders List */}
            {loading ? (
                <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center text-xs text-slate-500">
                    Loading your orders...
                </div>
            ) : filteredOrders.length === 0 ? (
                <div className="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-3">
                    <div className="w-11 h-11 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center mx-auto">
                        <Package size={20} />
                    </div>
                    <div className="space-y-1">
                        <h3 className="text-sm font-extrabold text-slate-900">
                            {orders.length === 0 ? "No AC Unit Orders Yet" : "No orders in this filter"}
                        </h3>
                        <p className="text-xs text-slate-500">
                            {orders.length === 0
                                ? "Recommended AC units from completed ocular inspections will appear here once ordered."
                                : "Try switching to All to see all your orders."}
                        </p>
                    </div>
                    {orders.length === 0 && onNavigate && (
                        <button
                            type="button"
                            onClick={() => onNavigate("bookings")}
                            className="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-bold cursor-pointer"
                        >
                            <span>Go to My Bookings</span>
                            <ArrowRight size={13} />
                        </button>
                    )}
                </div>
            ) : (
                <div className="space-y-4">
                    {filteredOrders.map((ord) => {
                        const dpStatus = ord.down_payment_status || "Pending Review";
                        const isPendingDpReview =
                            ord.order_status === "Pending Down Payment Review" ||
                            (dpStatus === "Pending Review" && !ord.fulfillment_type);
                        const isDpRejected =
                            dpStatus === "Rejected" || ord.order_status === "Down Payment Rejected";
                        const canSelectFulfillment =
                            ord.order_status === "Pending Fulfillment Selection" &&
                            dpStatus === "Approved";
                        const isAwaitingInstall =
                            ord.order_status === "Awaiting Installation Schedule";
                        const isInstallScheduled =
                            ord.order_status === "Installation Scheduled" ||
                            (Boolean(ord.installation_booking_id) && ord.order_status !== "Completed");
                        const isPickupOrDelivery = ["Awaiting Pickup", "Awaiting Delivery"].includes(
                            ord.order_status
                        );
                        const isCompleted = ord.order_status === "Completed";
                        const draft = getOrderDraft(ord);

                        return (
                            <div
                                key={ord.order_id}
                                className="bg-white rounded-2xl border border-slate-200/90 shadow-xs p-5 space-y-3.5 text-xs"
                            >
                                {/* Header Row */}
                                <div className="flex flex-col sm:flex-row sm:items-start justify-between gap-3">
                                    <div className="flex items-start gap-3 min-w-0">
                                        <div className="w-12 h-12 rounded-xl bg-slate-100 border border-slate-200 overflow-hidden flex items-center justify-center shrink-0">
                                            {ord.unit_image_url ? (
                                                <img
                                                    src={formatStorageUrl(ord.unit_image_url)}
                                                    alt={`${ord.brand} ${ord.model || ""}`}
                                                    className="w-full h-full object-cover"
                                                />
                                            ) : (
                                                <Package size={18} className="text-slate-400" />
                                            )}
                                        </div>
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <span className="font-mono text-xs font-bold text-blue-600">
                                                    Order #{ord.order_id}
                                                </span>
                                                <h2 className="text-sm font-extrabold text-slate-900 m-0">
                                                    {ord.brand} {ord.model || ""} ({ord.horsepower} HP)
                                                </h2>
                                                <StatusBadge status={ord.order_status} />
                                                {ord.fulfillment_type && (
                                                    <span className="px-2 py-0.5 rounded-md bg-blue-50 text-blue-700 border border-blue-200 font-bold text-[10.5px]">
                                                        {FULFILLMENT_LABELS[ord.fulfillment_type] || ord.fulfillment_type}
                                                    </span>
                                                )}
                                                {ord.warranty_waiver_acknowledged && (
                                                    <span className="px-2 py-0.5 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-bold text-[10.5px]">
                                                        Warranty Waiver Signed
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-[11px] text-slate-500">
                                                {ord.ac_type} · {ord.motor_type || "Inverter"}
                                                {ord.ocular_booking_id ? ` · Ocular #${ord.ocular_booking_id}` : ""}
                                                {ord.reference_number ? ` · Ref: ${ord.reference_number}` : ""}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex items-center gap-2 shrink-0 flex-wrap">
                                        {Array.isArray(ord.receipts) && ord.receipts.length > 0 && (
                                            <ReceiptActionButton receipts={ord.receipts} />
                                        )}
                                        {ord.manager_receipt_url && (
                                            <a
                                                href={formatStorageUrl(ord.manager_receipt_url)}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px]"
                                            >
                                                Final Receipt
                                            </a>
                                        )}
                                    </div>
                                </div>

                                {/* Compact Price Strip */}
                                <div className="grid grid-cols-2 sm:grid-cols-4 gap-2.5 pt-2 border-t border-slate-100">
                                    <div className="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                        <span className="block text-[10px] font-bold uppercase text-slate-400">Unit Price</span>
                                        <span className="text-xs font-extrabold text-slate-900">{formatCurrency(ord.unit_price)}</span>
                                    </div>
                                    <div className="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                        <span className="block text-[10px] font-bold uppercase text-slate-400">
                                            Down Payment ({ord.payment_method || "Paid"})
                                        </span>
                                        <span className="text-xs font-extrabold text-emerald-700">
                                            {formatCurrency(ord.down_payment_amount)}
                                        </span>
                                    </div>
                                    <div className="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                        <span className="block text-[10px] font-bold uppercase text-slate-400">Remaining Balance</span>
                                        <span className="text-xs font-extrabold text-slate-900">
                                            {formatCurrency(ord.remaining_unit_balance)}
                                        </span>
                                    </div>
                                    <div className="px-3 py-2 rounded-xl bg-slate-50 border border-slate-100">
                                        <span className="block text-[10px] font-bold uppercase text-slate-400">Delivery Fee</span>
                                        <span className="text-xs font-extrabold text-slate-900">
                                            {Number(ord.delivery_fee || 0) > 0 ? formatCurrency(ord.delivery_fee) : "₱0.00"}
                                        </span>
                                    </div>
                                </div>

                                {/* State 1: Pending Down Payment Review */}
                                {isPendingDpReview && (
                                    <div className="rounded-xl bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-amber-900 font-medium flex items-center justify-between gap-2 flex-wrap">
                                        <span>
                                            Down payment is under Admin Assistant review. Fulfillment options unlock once approved.
                                        </span>
                                        <span className="text-[10.5px] font-bold px-2 py-0.5 rounded bg-amber-100 text-amber-800">
                                            Pending Review
                                        </span>
                                    </div>
                                )}

                                {/* State 2: Down Payment Rejected */}
                                {isDpRejected && (
                                    <div className="rounded-xl bg-rose-50 border border-rose-200 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                        <div className="space-y-0.5">
                                            <p className="font-bold text-rose-900 flex items-center gap-1.5">
                                                <AlertTriangle size={13} /> Down Payment Rejected
                                            </p>
                                            {ord.down_payment_review_notes && (
                                                <p className="text-[11px] text-rose-800">
                                                    Reason: <strong>{ord.down_payment_review_notes}</strong>
                                                </p>
                                            )}
                                        </div>
                                        <button
                                            type="button"
                                            onClick={() => openResubmitDpModal(ord)}
                                            className="px-3.5 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs shrink-0 cursor-pointer"
                                        >
                                            Resubmit Down Payment
                                        </button>
                                    </div>
                                )}

                                {/* State 3: Choose Fulfillment Preference */}
                                {canSelectFulfillment && (
                                    <div className="rounded-xl bg-blue-50/50 border border-blue-200 p-4 space-y-3">
                                        <div className="flex items-center justify-between gap-2 flex-wrap">
                                            <span className="text-[11px] font-extrabold uppercase tracking-wider text-blue-900">
                                                Choose Fulfillment Preference
                                            </span>
                                            <span className="text-[11px] font-bold text-emerald-700 inline-flex items-center gap-1">
                                                <CheckCircle2 size={13} /> Down Payment Approved
                                            </span>
                                        </div>

                                        <div className="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                                            {[
                                                { id: "pickup", title: "Pick Up", sub: "Store pick up · ₱0 delivery" },
                                                { id: "delivery", title: "Deliver", sub: "Drop-off · +₱500 delivery" },
                                                { id: "delivery_installation", title: "Deliver & Install", sub: "Company delivery & install" },
                                            ].map((opt) => {
                                                const active = draft.choice === opt.id;
                                                return (
                                                    <button
                                                        key={opt.id}
                                                        type="button"
                                                        onClick={() => updateOrderDraft(ord.order_id, { choice: opt.id })}
                                                        className={`text-left p-3 rounded-xl border-2 transition cursor-pointer ${
                                                            active
                                                                ? "border-blue-600 bg-white text-blue-950 shadow-2xs"
                                                                : "border-slate-200 bg-white/80 hover:border-blue-300 text-slate-700"
                                                        }`}
                                                    >
                                                        <span className="font-extrabold block text-xs">{opt.title}</span>
                                                        <span className="text-[11px] text-slate-500 block mt-0.5">{opt.sub}</span>
                                                    </button>
                                                );
                                            })}
                                        </div>

                                        {draft.choice !== "pickup" && (
                                            <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                                                <div>
                                                    <label className="block text-[11px] font-bold text-slate-700 mb-1">
                                                        Delivery Address
                                                    </label>
                                                    <input
                                                        type="text"
                                                        value={draft.delivery_address}
                                                        onChange={(e) =>
                                                            updateOrderDraft(ord.order_id, { delivery_address: e.target.value })
                                                        }
                                                        className="w-full px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs"
                                                        placeholder="Complete delivery address"
                                                    />
                                                </div>
                                                <div>
                                                    <label className="block text-[11px] font-bold text-slate-700 mb-1">
                                                        Contact Number
                                                    </label>
                                                    <input
                                                        type="text"
                                                        value={draft.contact_number}
                                                        onChange={(e) =>
                                                            updateOrderDraft(ord.order_id, { contact_number: e.target.value })
                                                        }
                                                        className="w-full px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs"
                                                        placeholder="09XX XXX XXXX"
                                                    />
                                                </div>
                                            </div>
                                        )}

                                        <div className="flex justify-end">
                                            <button
                                                type="button"
                                                disabled={submittingFulfillmentId === ord.order_id}
                                                onClick={() => handleConfirmFulfillmentClick(ord)}
                                                className="px-4 py-2 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] disabled:opacity-50 text-white font-bold text-xs cursor-pointer"
                                            >
                                                {submittingFulfillmentId === ord.order_id
                                                    ? "Saving..."
                                                    : `Confirm ${FULFILLMENT_LABELS[draft.choice]}`}
                                            </button>
                                        </div>
                                    </div>
                                )}

                                {/* State 4: Awaiting Pickup / Delivery */}
                                {isPickupOrDelivery && (
                                    <div className="rounded-xl bg-slate-50 border border-slate-200 px-3.5 py-2.5 text-slate-700 flex items-center justify-between gap-2 flex-wrap">
                                        <span>
                                            {ord.order_status === "Awaiting Pickup"
                                                ? "Unit reserved for store pick up. Settle remaining balance upon release."
                                                : "Unit queued for delivery. Our team will coordinate drop-off."}
                                        </span>
                                        <StatusBadge status={ord.order_status} />
                                    </div>
                                )}

                                {/* State 5: Awaiting Installation Schedule */}
                                {isAwaitingInstall && (
                                    <div className="rounded-xl bg-blue-50 border border-blue-200 px-3.5 py-2.5 text-blue-950 flex items-center justify-between gap-2 flex-wrap">
                                        <span>
                                            <strong>Awaiting Schedule Confirmation:</strong> Manager or Admin Assistant will confirm your Deliver &amp; Install date and send prior notice.
                                        </span>
                                    </div>
                                )}

                                {/* State 6: Installation Scheduled */}
                                {isInstallScheduled && (
                                    <div className="rounded-xl bg-indigo-50 border border-indigo-200 px-3.5 py-2.5 text-indigo-950 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                        <div className="flex items-center gap-2 flex-wrap">
                                            <Calendar size={14} className="text-indigo-600 shrink-0" />
                                            <span className="font-bold">Installation Scheduled:</span>
                                            <span>
                                                {ord.installation_scheduled_date
                                                    ? formatDateTime(ord.installation_scheduled_date)
                                                    : `Booking #${ord.installation_booking_id}`}
                                            </span>
                                            {ord.installation_lead_technician_name && (
                                                <span className="text-indigo-800">
                                                    · Tech: <strong>{ord.installation_lead_technician_name}</strong>
                                                    {ord.installation_assistant_technician_name
                                                        ? ` & ${ord.installation_assistant_technician_name}`
                                                        : ""}
                                                </span>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-2 shrink-0">
                                            {ord.installation_booking_status && (
                                                <StatusBadge status={ord.installation_booking_status} />
                                            )}
                                            {onNavigate && (
                                                <button
                                                    type="button"
                                                    onClick={() => onNavigate("bookings")}
                                                    className="px-3 py-1 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-[11px] cursor-pointer"
                                                >
                                                    View Booking
                                                </button>
                                            )}
                                        </div>
                                    </div>
                                )}

                                {/* State 7: Completed */}
                                {isCompleted && (
                                    <div className="rounded-xl bg-emerald-50 border border-emerald-200 px-3.5 py-2.5 text-emerald-900 flex items-center justify-between gap-2 flex-wrap">
                                        <span className="font-semibold">
                                            Order completed. View warranty &amp; PMS countdown in Purchase History.
                                        </span>
                                        {onNavigate && (
                                            <button
                                                type="button"
                                                onClick={() => onNavigate("warranty")}
                                                className="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] cursor-pointer"
                                            >
                                                Purchase History
                                            </button>
                                        )}
                                    </div>
                                )}
                            </div>
                        );
                    })}
                </div>
            )}

            {/* Mandatory Warranty Warning Modal for Pick Up / Deliver */}
            <Modal
                open={Boolean(waiverOrder)}
                onCancel={() => !submittingFulfillmentId && setWaiverOrder(null)}
                onClose={() => !submittingFulfillmentId && setWaiverOrder(null)}
                title="Warranty Notice"
                subtitle={
                    waiverOrder
                        ? `Order #${waiverOrder.order_id} · ${FULFILLMENT_LABELS[waiverChoice] || ""}`
                        : undefined
                }
                maxWidth="md"
            >
                <div className="space-y-4 text-xs">
                    <div className="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-950 flex items-start gap-2.5">
                        <ShieldAlert size={18} className="text-amber-600 shrink-0 mt-0.5" />
                        <p className="leading-relaxed m-0">
                            Picking up or having the unit delivered without installation by{" "}
                            <strong>Cooling Tower Airconditioning Services</strong> means any damage caused by DIY or third-party technician installation{" "}
                            <strong>can void the warranty</strong>.
                        </p>
                    </div>

                    <label className="flex items-start gap-2.5 p-3 rounded-xl border border-slate-200 bg-slate-50 cursor-pointer">
                        <input
                            type="checkbox"
                            checked={waiverChecked}
                            onChange={(e) => setWaiverChecked(e.target.checked)}
                            className="mt-0.5 rounded border-slate-400 text-blue-600"
                        />
                        <span className="font-semibold text-slate-800">
                            I understand and accept this warranty condition for {FULFILLMENT_LABELS[waiverChoice] || "this option"}.
                        </span>
                    </label>

                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            disabled={Boolean(submittingFulfillmentId)}
                            onClick={() => setWaiverOrder(null)}
                            className="px-3.5 py-2 rounded-lg border border-slate-200 bg-white text-slate-600 font-bold cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="button"
                            disabled={!waiverChecked || Boolean(submittingFulfillmentId)}
                            onClick={() => submitFulfillmentChoice(waiverOrder, waiverChoice, true)}
                            className="px-4 py-2 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] disabled:opacity-50 text-white font-bold cursor-pointer"
                        >
                            {submittingFulfillmentId ? "Saving..." : `Confirm ${FULFILLMENT_LABELS[waiverChoice] || ""}`}
                        </button>
                    </div>
                </div>
            </Modal>

            {/* Resubmit Down Payment Modal */}
            <Modal
                open={Boolean(resubmitOrder)}
                onCancel={() => !resubmittingDp && setResubmitOrder(null)}
                onClose={() => !resubmittingDp && setResubmitOrder(null)}
                title={`Resubmit Down Payment — Order #${resubmitOrder?.order_id || ""}`}
                maxWidth="md"
            >
                <form onSubmit={handleResubmitDownPayment} className="space-y-3.5 text-xs">
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label className="block font-bold text-slate-700 mb-1">Payment Method</label>
                            <select
                                value={resubmitForm.payment_method}
                                onChange={(e) =>
                                    setResubmitForm((p) => ({ ...p, payment_method: e.target.value }))
                                }
                                className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                            >
                                <option value="GCash">GCash</option>
                                <option value="Bank Transfer">Bank Transfer</option>
                                <option value="Cash">Cash</option>
                            </select>
                        </div>
                        <div>
                            <label className="block font-bold text-slate-700 mb-1">Amount Paid (₱)</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                required
                                value={resubmitForm.down_payment_amount}
                                onChange={(e) =>
                                    setResubmitForm((p) => ({ ...p, down_payment_amount: e.target.value }))
                                }
                                className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                            />
                        </div>
                    </div>

                    {["GCash", "Bank Transfer"].includes(resubmitForm.payment_method) && (
                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">Reference Number *</label>
                                <input
                                    type="text"
                                    required
                                    value={resubmitForm.reference_number}
                                    onChange={(e) =>
                                        setResubmitForm((p) => ({ ...p, reference_number: e.target.value }))
                                    }
                                    placeholder="Reference #"
                                    className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                                />
                            </div>
                            <div>
                                <label className="block font-bold text-slate-700 mb-1">Sender Name</label>
                                <input
                                    type="text"
                                    value={resubmitForm.sender_name}
                                    onChange={(e) =>
                                        setResubmitForm((p) => ({ ...p, sender_name: e.target.value }))
                                    }
                                    className="w-full px-3 py-2 rounded-lg border border-slate-300 bg-white"
                                />
                            </div>
                        </div>
                    )}

                    <div>
                        <label className="block font-bold text-slate-700 mb-1">Upload Updated Receipt</label>
                        <input
                            type="file"
                            accept="image/*"
                            onChange={(e) =>
                                setResubmitForm((p) => ({ ...p, receipt_image: e.target.files?.[0] || null }))
                            }
                            className="w-full text-xs text-slate-600"
                        />
                    </div>

                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            type="button"
                            disabled={resubmittingDp}
                            onClick={() => setResubmitOrder(null)}
                            className="px-3.5 py-2 rounded-lg border border-slate-200 bg-white text-slate-600 font-bold cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={resubmittingDp}
                            className="px-4 py-2 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] disabled:opacity-50 text-white font-bold cursor-pointer"
                        >
                            {resubmittingDp ? "Submitting..." : "Submit Updated Proof"}
                        </button>
                    </div>
                </form>
            </Modal>
        </div>
    );
}

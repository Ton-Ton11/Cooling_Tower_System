import { useCallback, useEffect, useMemo, useState } from "react";
import Modal from "../../Components/Modal";
import StatusBadge from "../../Components/StatusBadge";
import BookingCalendarPicker from "../../Components/BookingCalendarPicker";
import {
    getTodayLocalYmd,
    resolveScheduleSlots,
} from "../../utils/bookingSchedule";
import {
    ADMIN_ASSISTANT_ENDPOINTS,
    extractErrorMessage,
    formatCurrency,
    formatDateTime,
    formatStorageUrl,
} from "../../utils/superAdmin";

const FILTER_TABS = [
    { id: "All", label: "All", countKey: "all" },
    {
        id: "Pending Down Payment Review",
        label: "Pending DP Review",
        countKey: "pending_dp_review",
    },
    {
        id: "Pending Fulfillment Selection",
        label: "Pending Fulfillment",
        countKey: "pending_fulfillment",
    },
    {
        id: "Awaiting Installation Schedule",
        label: "Awaiting Install",
        countKey: "awaiting_install",
    },
    {
        id: "pickup_delivery",
        label: "Pickup / Delivery",
        countKey: "pickup_delivery",
    },
    {
        id: "Installation Scheduled",
        label: "Scheduled",
        countKey: "scheduled",
    },
    {
        id: "Down Payment Rejected",
        label: "Rejected",
        countKey: "dp_rejected",
    },
    { id: "Completed", label: "Completed", countKey: "completed" },
];

const FULFILLMENT_LABELS = {
    pickup: "Pick Up",
    delivery: "Deliver",
    delivery_installation: "Deliver & Install",
};

function getTechUnavailableStatusOnDate(tech, dateYmd) {
    if (!tech || !dateYmd) return null;
    const schedules = Array.isArray(tech.status_schedules)
        ? tech.status_schedules
        : [];
    return (
        schedules.find(
            (s) =>
                s &&
                s.is_active !== false &&
                s.start_date <= dateYmd &&
                (!s.end_date || s.end_date >= dateYmd),
        ) || null
    );
}

function DetailItem({ label, value, mono = false, className = "" }) {
    return (
        <div className={className}>
            <span className="block text-[10px] font-bold uppercase tracking-wider text-slate-400">
                {label}
            </span>
            <span
                className={`block text-xs font-semibold text-slate-800 break-words mt-0.5 ${
                    mono ? "font-mono" : ""
                }`}
            >
                {value || "—"}
            </span>
        </div>
    );
}

export default function AcUnitOrders({
    addToast,
    onDataChanged,
    endpoints,
    onNavigate,
}) {
    const ep = endpoints || ADMIN_ASSISTANT_ENDPOINTS;

    const [orders, setOrders] = useState([]);
    const [counts, setCounts] = useState({});
    const [technicians, setTechnicians] = useState([]);
    const [scheduleConfig, setScheduleConfig] = useState(null);
    const [loading, setLoading] = useState(true);
    const [activeTab, setActiveTab] = useState("All");
    const [search, setSearch] = useState("");

    // Primary Manage Modal
    const [manageOrderId, setManageOrderId] = useState(null);
    const [manageOrderSnapshot, setManageOrderSnapshot] = useState(null);

    // Confirmation Modals: 'approve' | 'reject' | 'undo' | null
    const [confirmAction, setConfirmAction] = useState(null);
    const [rejectReason, setRejectReason] = useState("");
    const [submittingAction, setSubmittingAction] = useState(false);

    // Receipt Proof Lightbox
    const [receiptPreviewUrl, setReceiptPreviewUrl] = useState(null);

    // Deliver & Install Scheduling Modal
    const [scheduleOrder, setScheduleOrder] = useState(null);
    const [scheduleForm, setScheduleForm] = useState({
        scheduled_date: "",
        preferred_time: "08:00",
        lead_technician_id: "",
        assistant_technician_id: "",
        additional_technician_ids: [],
        delivery_fee: "500",
        override_unavailable: false,
        override_reason: "",
        notes: "",
    });
    const [scheduleSubmitting, setScheduleSubmitting] = useState(false);

    const scheduleSlots = useMemo(
        () => resolveScheduleSlots(scheduleConfig),
        [scheduleConfig],
    );

    const fetchOrders = useCallback(
        async (showLoader = true) => {
            if (!ep.unitOrders) return;
            if (showLoader) setLoading(true);
            try {
                const { data } = await window.axios.get(ep.unitOrders);
                const list = Array.isArray(data?.data) ? data.data : [];
                setOrders(list);
                setCounts(data?.counts || {});
                setTechnicians(
                    Array.isArray(data?.technicians) ? data.technicians : [],
                );
                setScheduleConfig(data?.schedule_config || null);
            } catch (err) {
                addToast?.(
                    extractErrorMessage(err, "Unable to load AC unit orders."),
                    "error",
                );
            } finally {
                setLoading(false);
            }
        },
        [ep.unitOrders, addToast],
    );

    useEffect(() => {
        fetchOrders(true);
    }, [fetchOrders]);

    const manageOrder = useMemo(() => {
        if (!manageOrderId) return null;
        return (
            orders.find((o) => Number(o.order_id) === Number(manageOrderId)) ||
            manageOrderSnapshot ||
            null
        );
    }, [orders, manageOrderId, manageOrderSnapshot]);

    const filteredOrders = useMemo(() => {
        const q = search.trim().toLowerCase();
        return orders.filter((ord) => {
            if (activeTab === "pickup_delivery") {
                if (
                    !["Awaiting Pickup", "Awaiting Delivery"].includes(
                        ord.order_status,
                    )
                ) {
                    return false;
                }
            } else if (activeTab !== "All" && ord.order_status !== activeTab) {
                return false;
            }

            if (!q) return true;
            const hay = [
                `#${ord.order_id}`,
                ord.ocular_booking_id ? `#${ord.ocular_booking_id}` : "",
                ord.client_name,
                ord.client_email,
                ord.client_contact_number,
                ord.client_company_name,
                ord.delivery_address,
                ord.brand,
                ord.model,
                ord.serial_number,
                ord.payment_method,
                ord.reference_number,
                ord.sender_name,
                ord.order_status,
            ]
                .filter(Boolean)
                .join(" ")
                .toLowerCase();

            return hay.includes(q);
        });
    }, [orders, activeTab, search]);

    const openManageModal = (ord) => {
        setManageOrderId(ord.order_id);
        setManageOrderSnapshot(ord);
        setConfirmAction(null);
        setRejectReason("");
    };

    const closeManageModal = () => {
        if (submittingAction) return;
        setManageOrderId(null);
        setManageOrderSnapshot(null);
        setConfirmAction(null);
        setRejectReason("");
    };

    const applyUpdatedOrder = (updatedOrder) => {
        if (!updatedOrder?.order_id) return;
        setManageOrderSnapshot(updatedOrder);
        setOrders((prev) =>
            prev.map((o) =>
                Number(o.order_id) === Number(updatedOrder.order_id)
                    ? updatedOrder
                    : o,
            ),
        );
    };

    const handleConfirmApproveDp = async () => {
        if (!manageOrder?.order_id || !ep.reviewUnitOrderDownPayment) return;
        setSubmittingAction(true);
        try {
            const { data } = await window.axios.post(
                ep.reviewUnitOrderDownPayment(manageOrder.order_id),
                { decision: "approve" },
            );
            if (data?.data) {
                applyUpdatedOrder(data.data);
            }
            addToast?.(
                data?.message ||
                    `Down payment approved for Order #${manageOrder.order_id}.`,
                "success",
            );
            setConfirmAction(null);
            await fetchOrders(false);
            onDataChanged?.();
        } catch (err) {
            addToast?.(
                extractErrorMessage(err, "Failed to approve down payment."),
                "error",
            );
        } finally {
            setSubmittingAction(false);
        }
    };

    const handleConfirmRejectDp = async () => {
        if (!manageOrder?.order_id || !ep.reviewUnitOrderDownPayment) return;
        const reason = rejectReason.trim();
        if (reason.length < 2) {
            addToast?.("Enter a brief rejection reason.", "error");
            return;
        }
        setSubmittingAction(true);
        try {
            const { data } = await window.axios.post(
                ep.reviewUnitOrderDownPayment(manageOrder.order_id),
                { decision: "reject", reason },
            );
            if (data?.data) {
                applyUpdatedOrder(data.data);
            }
            addToast?.(
                data?.message ||
                    `Down payment rejected for Order #${manageOrder.order_id}.`,
                "success",
            );
            setConfirmAction(null);
            setRejectReason("");
            await fetchOrders(false);
            onDataChanged?.();
        } catch (err) {
            addToast?.(
                extractErrorMessage(err, "Failed to reject down payment."),
                "error",
            );
        } finally {
            setSubmittingAction(false);
        }
    };

    const handleConfirmUndoReview = async () => {
        if (!manageOrder?.order_id || !ep.undoUnitOrderDownPaymentReview) return;
        setSubmittingAction(true);
        try {
            const { data } = await window.axios.post(
                ep.undoUnitOrderDownPaymentReview(manageOrder.order_id),
            );
            if (data?.data) {
                applyUpdatedOrder(data.data);
            }
            addToast?.(
                data?.message ||
                    `Review undone for Order #${manageOrder.order_id}.`,
                "success",
            );
            setConfirmAction(null);
            await fetchOrders(false);
            onDataChanged?.();
        } catch (err) {
            addToast?.(
                extractErrorMessage(err, "Failed to undo review decision."),
                "error",
            );
        } finally {
            setSubmittingAction(false);
        }
    };

    const openScheduleInstallModal = (ord) => {
        setScheduleOrder(ord);
        setScheduleForm({
            scheduled_date: "",
            preferred_time: "08:00",
            lead_technician_id: ord.ocular_lead_technician_id
                ? String(ord.ocular_lead_technician_id)
                : "",
            assistant_technician_id: "",
            additional_technician_ids: [],
            delivery_fee: String(
                Number(ord.delivery_fee || 0) > 0
                    ? Number(ord.delivery_fee)
                    : 500,
            ),
            override_unavailable: false,
            override_reason: "",
            notes: "",
        });
    };

    const handleSubmitScheduleInstall = async (e) => {
        e.preventDefault();
        if (!scheduleOrder?.order_id || !ep.scheduleUnitOrderInstallation) {
            return;
        }
        if (!scheduleForm.scheduled_date) {
            addToast?.("Select an installation date.", "error");
            return;
        }
        if (!scheduleForm.lead_technician_id) {
            addToast?.("Select a Lead Technician.", "error");
            return;
        }
        if (
            scheduleForm.override_unavailable &&
            !scheduleForm.override_reason.trim()
        ) {
            addToast?.("Enter a brief override reason.", "error");
            return;
        }
        setScheduleSubmitting(true);
        try {
            const payload = {
                scheduled_date: scheduleForm.scheduled_date,
                preferred_time: scheduleForm.preferred_time || "08:00",
                lead_technician_id: Number(scheduleForm.lead_technician_id),
                assistant_technician_id: scheduleForm.assistant_technician_id
                    ? Number(scheduleForm.assistant_technician_id)
                    : null,
                additional_technician_ids: (
                    scheduleForm.additional_technician_ids || []
                )
                    .map(Number)
                    .filter(
                        (id) =>
                            id > 0 &&
                            id !== Number(scheduleForm.lead_technician_id) &&
                            id !==
                                Number(
                                    scheduleForm.assistant_technician_id || 0,
                                ),
                    ),
                delivery_fee:
                    scheduleForm.delivery_fee !== ""
                        ? Number(scheduleForm.delivery_fee)
                        : null,
                override_unavailable: Boolean(
                    scheduleForm.override_unavailable,
                ),
                override_reason: scheduleForm.override_unavailable
                    ? scheduleForm.override_reason.trim()
                    : null,
                notes: scheduleForm.notes.trim() || null,
            };
            const { data } = await window.axios.post(
                ep.scheduleUnitOrderInstallation(scheduleOrder.order_id),
                payload,
            );
            addToast?.(
                data?.message || "Deliver & Install scheduled.",
                "success",
            );
            setScheduleOrder(null);
            await fetchOrders(false);
            onDataChanged?.();
        } catch (err) {
            addToast?.(
                extractErrorMessage(
                    err,
                    "Failed to schedule Deliver & Install.",
                ),
                "error",
            );
        } finally {
            setScheduleSubmitting(false);
        }
    };

    const hasOverlayOpen =
        Boolean(confirmAction) ||
        Boolean(receiptPreviewUrl) ||
        Boolean(scheduleOrder);

    return (
        <div className="space-y-5">
            {/* Header */}
            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 className="page-title">AC Unit Orders</h1>
                    <p className="page-subtitle">
                        Verify down payments, review customer details, and
                        manage fulfillment.
                    </p>
                </div>
                <button
                    type="button"
                    onClick={() => fetchOrders(true)}
                    disabled={loading}
                    className="btn-secondary btn-sm self-start sm:self-auto"
                >
                    {loading ? "Refreshing..." : "Refresh"}
                </button>
            </div>

            {/* Filter Tabs & Search */}
            <div className="card">
                <div className="p-4 border-b border-gray-100 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-1.5">
                        {FILTER_TABS.map((tab) => {
                            const cnt = Number(counts[tab.countKey] ?? 0);
                            const isActive = activeTab === tab.id;
                            return (
                                <button
                                    key={tab.id}
                                    type="button"
                                    onClick={() => setActiveTab(tab.id)}
                                    className={`px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer inline-flex items-center gap-1.5 ${
                                        isActive
                                            ? "bg-blue-600 text-white shadow-xs"
                                            : "bg-gray-100 text-gray-700 hover:bg-gray-200"
                                    }`}
                                >
                                    <span>{tab.label}</span>
                                    <span
                                        className={`px-1.5 py-0.5 rounded-full text-[10px] font-extrabold ${
                                            isActive
                                                ? "bg-white/20 text-white"
                                                : cnt > 0 &&
                                                    tab.id ===
                                                        "Pending Down Payment Review"
                                                  ? "bg-amber-200 text-amber-900"
                                                  : "bg-white text-gray-600"
                                        }`}
                                    >
                                        {cnt}
                                    </span>
                                </button>
                            );
                        })}
                    </div>

                    <div className="w-full lg:w-72">
                        <input
                            type="search"
                            aria-label="Search AC unit orders"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Search order #, customer, unit, ref #..."
                            className="input-field text-xs py-2 px-3 w-full"
                        />
                    </div>
                </div>

                {/* Orders List */}
                {loading ? (
                    <div className="p-6 space-y-3">
                        {[1, 2, 3].map((i) => (
                            <div
                                key={i}
                                className="h-24 bg-gray-100 rounded-xl animate-pulse"
                            />
                        ))}
                    </div>
                ) : filteredOrders.length === 0 ? (
                    <div className="p-10 text-center text-sm text-gray-500">
                        No AC unit orders found.
                    </div>
                ) : (
                    <div className="divide-y divide-gray-100">
                        {filteredOrders.map((ord) => {
                            const proofUrl = ord.down_payment_receipt_url
                                ? formatStorageUrl(ord.down_payment_receipt_url)
                                : null;
                            const unitImgUrl = ord.unit_image_url
                                ? formatStorageUrl(ord.unit_image_url)
                                : null;
                            const isPendingDp =
                                ord.order_status ===
                                "Pending Down Payment Review";
                            const isAwaitingInstall =
                                ord.order_status ===
                                "Awaiting Installation Schedule";
                            const fulfillmentText = ord.fulfillment_type
                                ? FULFILLMENT_LABELS[ord.fulfillment_type] ||
                                  String(ord.fulfillment_type).replace(
                                      /_/g,
                                      " & ",
                                  )
                                : "Pending choice";

                            return (
                                <div
                                    key={ord.order_id}
                                    className={`p-4 sm:p-5 transition hover:bg-slate-50/70 ${
                                        isPendingDp
                                            ? "bg-amber-50/25"
                                            : isAwaitingInstall
                                              ? "bg-blue-50/20"
                                              : ""
                                    }`}
                                >
                                    <div className="flex flex-col xl:flex-row xl:items-center justify-between gap-4">
                                        {/* Left: Full Verifiable Details */}
                                        <div className="flex-1 min-w-0 space-y-3">
                                            {/* Row 1: Order Header & Status */}
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="font-mono text-xs font-extrabold text-blue-600">
                                                    Order #{ord.order_id}
                                                </span>
                                                <StatusBadge
                                                    status={ord.order_status}
                                                />
                                                {ord.ocular_booking_id && (
                                                    <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-[11px] font-semibold">
                                                        Ocular #
                                                        {ord.ocular_booking_id}
                                                    </span>
                                                )}
                                                {ord.warranty_waiver_acknowledged && (
                                                    <span className="px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-200 text-[10px] font-bold">
                                                        Warranty Waiver Signed
                                                    </span>
                                                )}
                                                {ord.down_payment_reviewed_by_name && (
                                                    <span className="text-[11px] text-slate-500">
                                                        {ord.down_payment_status ===
                                                        "Rejected"
                                                            ? "Rejected by "
                                                            : "Approved by "}
                                                        <strong className="text-slate-700">
                                                            {
                                                                ord.down_payment_reviewed_by_name
                                                            }
                                                        </strong>
                                                    </span>
                                                )}
                                                {ord.created_at && (
                                                    <span className="text-[11px] text-slate-400">
                                                        ·{" "}
                                                        {formatDateTime(
                                                            ord.created_at,
                                                        )}
                                                    </span>
                                                )}
                                            </div>

                                            {/* Row 2: Organized 3-Column Verifiable Details Grid */}
                                            <div className="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                                                {/* Customer Column */}
                                                <div className="rounded-xl border border-slate-200/80 bg-white p-3 space-y-1">
                                                    <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                                                        Customer
                                                    </span>
                                                    <p className="font-bold text-slate-900 truncate">
                                                        {ord.client_name}
                                                        {ord.client_company_name && (
                                                            <span className="ml-1 font-medium text-blue-700">
                                                                (
                                                                {
                                                                    ord.client_company_name
                                                                }
                                                                )
                                                            </span>
                                                        )}
                                                    </p>
                                                    <p className="text-[11px] text-slate-600 truncate">
                                                        {ord.client_contact_number ||
                                                            "No contact"}
                                                        {ord.client_email
                                                            ? ` · ${ord.client_email}`
                                                            : ""}
                                                    </p>
                                                    <p className="text-[11px] text-slate-500 truncate">
                                                        {ord.delivery_address ||
                                                            ord.client_address ||
                                                            "No address"}
                                                    </p>
                                                </div>

                                                {/* AC Unit Column */}
                                                <div className="rounded-xl border border-slate-200/80 bg-white p-3 flex items-start gap-2.5">
                                                    {unitImgUrl && (
                                                        <img
                                                            src={unitImgUrl}
                                                            alt={`${ord.brand} ${ord.model || ""}`}
                                                            className="w-11 h-11 rounded-lg object-cover border border-slate-200 shrink-0"
                                                            onError={(e) => {
                                                                e.currentTarget.style.display =
                                                                    "none";
                                                            }}
                                                        />
                                                    )}
                                                    <div className="min-w-0 space-y-0.5">
                                                        <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                                                            AC Unit
                                                        </span>
                                                        <p className="font-bold text-slate-900 truncate">
                                                            {ord.brand}{" "}
                                                            {ord.model || ""} (
                                                            {ord.horsepower} HP)
                                                        </p>
                                                        <p className="text-[11px] text-slate-600 truncate">
                                                            {ord.ac_type} ·{" "}
                                                            {ord.motor_type}
                                                            {ord.quantity > 1
                                                                ? ` · Qty ${ord.quantity}`
                                                                : ""}
                                                        </p>
                                                        <p className="text-[11px] text-slate-500 truncate">
                                                            {ord.serial_number
                                                                ? `S/N: ${ord.serial_number}`
                                                                : "No S/N"}
                                                            {ord.unit_inventory_status
                                                                ? ` · ${ord.unit_inventory_status}`
                                                                : ""}
                                                        </p>
                                                    </div>
                                                </div>

                                                {/* Payment & Fulfillment Column */}
                                                <div className="rounded-xl border border-slate-200/80 bg-white p-3 flex items-start justify-between gap-2.5">
                                                    <div className="min-w-0 space-y-0.5">
                                                        <span className="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">
                                                            Payment &amp;
                                                            Fulfillment
                                                        </span>
                                                        <p className="font-bold text-slate-900">
                                                            DP:{" "}
                                                            <span className="text-emerald-700">
                                                                {formatCurrency(
                                                                    ord.down_payment_amount,
                                                                )}
                                                            </span>{" "}
                                                            <span className="font-normal text-slate-500">
                                                                /{" "}
                                                                {formatCurrency(
                                                                    ord.total_unit_price ||
                                                                        ord.unit_price,
                                                                )}
                                                            </span>
                                                        </p>
                                                        <p className="text-[11px] text-slate-600 truncate">
                                                            {ord.payment_method ||
                                                                "—"}
                                                            {ord.reference_number
                                                                ? ` · Ref: ${ord.reference_number}`
                                                                : ""}
                                                        </p>
                                                        <p className="text-[11px] text-slate-500 truncate">
                                                            Fulfillment:{" "}
                                                            <strong className="text-slate-700">
                                                                {
                                                                    fulfillmentText
                                                                }
                                                            </strong>
                                                            {ord.installation_booking_id && (
                                                                <>
                                                                    {" · "}
                                                                    Install #
                                                                    {
                                                                        ord.installation_booking_id
                                                                    }
                                                                </>
                                                            )}
                                                        </p>
                                                    </div>

                                                    {proofUrl && (
                                                        <button
                                                            type="button"
                                                            onClick={() =>
                                                                setReceiptPreviewUrl(
                                                                    proofUrl,
                                                                )
                                                            }
                                                            title="View receipt proof"
                                                            className="w-11 h-11 rounded-lg border border-slate-200 overflow-hidden bg-slate-100 shrink-0 hover:ring-2 hover:ring-blue-400 transition cursor-pointer"
                                                        >
                                                            <img
                                                                src={proofUrl}
                                                                alt="Payment proof"
                                                                className="w-full h-full object-cover"
                                                            />
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        </div>

                                        {/* Right: Single Manage Action Button */}
                                        <div className="flex items-center justify-end gap-2 shrink-0">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    openManageModal(ord)
                                                }
                                                className="btn-primary btn-sm px-4"
                                            >
                                                Manage
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </div>

            {/* ── Manage Order Modal (Full Details + Reject / Approve DP / Undo / Schedule) ── */}
            <Modal
                open={Boolean(manageOrder)}
                onClose={closeManageModal}
                onCancel={closeManageModal}
                closeable={!hasOverlayOpen && !submittingAction}
                title={
                    manageOrder ? `Manage Order #${manageOrder.order_id}` : ""
                }
                maxWidth="2xl"
                showFooter={false}
            >
                {manageOrder &&
                    (() => {
                        const ord = manageOrder;
                        const proofUrl = ord.down_payment_receipt_url
                            ? formatStorageUrl(ord.down_payment_receipt_url)
                            : null;
                        const isPendingDp =
                            ord.order_status === "Pending Down Payment Review";
                        const isRejectedDp =
                            ord.order_status === "Down Payment Rejected";
                        const isAwaitingInstall =
                            ord.order_status ===
                            "Awaiting Installation Schedule";
                        const isAwaitingPickupOrDelivery = [
                            "Awaiting Pickup",
                            "Awaiting Delivery",
                        ].includes(ord.order_status);
                        const canUndo =
                            Boolean(ord.can_undo_down_payment_review) &&
                            Boolean(ep.undoUnitOrderDownPaymentReview);
                        const fulfillmentText = ord.fulfillment_type
                            ? FULFILLMENT_LABELS[ord.fulfillment_type] ||
                              String(ord.fulfillment_type).replace(/_/g, " & ")
                            : "Pending customer choice";

                        return (
                            <div className="space-y-4">
                                {/* Top Status Strip */}
                                <div className="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <StatusBadge
                                            status={ord.order_status}
                                        />
                                        {ord.ocular_booking_id && (
                                            <span className="px-2 py-0.5 rounded-md bg-slate-100 text-slate-600 text-xs font-semibold">
                                                Ocular #{ord.ocular_booking_id}
                                            </span>
                                        )}
                                        {ord.warranty_waiver_acknowledged && (
                                            <span className="px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-200 text-[11px] font-bold">
                                                Warranty Waiver Signed
                                            </span>
                                        )}
                                    </div>
                                    {ord.created_at && (
                                        <span className="text-xs text-slate-400">
                                            {formatDateTime(ord.created_at)}
                                        </span>
                                    )}
                                </div>

                                {/* Section 1: Customer Details */}
                                <div className="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5">
                                    <h3 className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        Customer Details
                                    </h3>
                                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                        <DetailItem
                                            label="Customer Name"
                                            value={ord.client_name}
                                        />
                                        <DetailItem
                                            label="Account Type"
                                            value={
                                                ord.client_company_name
                                                    ? `Business — ${ord.client_company_name}`
                                                    : String(
                                                          ord.client_account_type ||
                                                              "Individual",
                                                      ).replace(/^\w/, (c) =>
                                                          c.toUpperCase(),
                                                      )
                                            }
                                        />
                                        <DetailItem
                                            label="Email"
                                            value={ord.client_email}
                                        />
                                        <DetailItem
                                            label="Contact Number"
                                            value={ord.client_contact_number}
                                        />
                                        <DetailItem
                                            label="Delivery / Service Address"
                                            value={
                                                ord.delivery_address ||
                                                ord.client_address
                                            }
                                            className="sm:col-span-2"
                                        />
                                    </div>
                                </div>

                                {/* Section 2: AC Unit & Fulfillment */}
                                <div className="rounded-xl border border-slate-200 bg-white p-3.5 space-y-2.5">
                                    <h3 className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        AC Unit &amp; Fulfillment
                                    </h3>
                                    <div className="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                        <DetailItem
                                            label="Brand & Model"
                                            value={`${ord.brand || ""} ${ord.model || ""}`.trim()}
                                            className="col-span-2 sm:col-span-1"
                                        />
                                        <DetailItem
                                            label="Specs"
                                            value={`${ord.horsepower} HP · ${ord.ac_type} · ${ord.motor_type}`}
                                        />
                                        <DetailItem
                                            label="Serial Number"
                                            value={ord.serial_number}
                                            mono
                                        />
                                        <DetailItem
                                            label="Inventory Status"
                                            value={ord.unit_inventory_status}
                                        />
                                        <DetailItem
                                            label="Ocular Technician"
                                            value={
                                                ord.ocular_lead_technician_name
                                            }
                                        />
                                        <DetailItem
                                            label="Fulfillment"
                                            value={fulfillmentText}
                                        />
                                        {ord.installation_booking_id && (
                                            <DetailItem
                                                label="Install Booking"
                                                value={`#${ord.installation_booking_id}${
                                                    ord.installation_scheduled_date
                                                        ? ` · ${ord.installation_scheduled_date}`
                                                        : ""
                                                }`}
                                                className="col-span-2 sm:col-span-3"
                                            />
                                        )}
                                    </div>
                                </div>

                                {/* Section 3: Payment & Proof */}
                                <div className="rounded-xl border border-slate-200 bg-white p-3.5 space-y-3">
                                    <h3 className="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
                                        Payment &amp; Proof
                                    </h3>
                                    <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                                        <DetailItem
                                            label="Unit Price"
                                            value={formatCurrency(
                                                ord.total_unit_price ||
                                                    ord.unit_price,
                                            )}
                                        />
                                        <DetailItem
                                            label="Down Payment"
                                            value={formatCurrency(
                                                ord.down_payment_amount,
                                            )}
                                        />
                                        <DetailItem
                                            label="Remaining Balance"
                                            value={formatCurrency(
                                                ord.remaining_unit_balance,
                                            )}
                                        />
                                        <DetailItem
                                            label="Delivery Fee"
                                            value={formatCurrency(
                                                ord.delivery_fee || 0,
                                            )}
                                        />
                                    </div>

                                    <div className="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2 border-t border-slate-100">
                                        <DetailItem
                                            label="Payment Method"
                                            value={ord.payment_method}
                                        />
                                        <DetailItem
                                            label="Reference Number"
                                            value={ord.reference_number}
                                            mono
                                        />
                                        <DetailItem
                                            label="Sender"
                                            value={[
                                                ord.sender_name,
                                                ord.sender_number,
                                            ]
                                                .filter(Boolean)
                                                .join(" · ")}
                                        />
                                    </div>

                                    {proofUrl ? (
                                        <div className="pt-2 border-t border-slate-100 flex items-center gap-3">
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setReceiptPreviewUrl(
                                                        proofUrl,
                                                    )
                                                }
                                                className="w-20 h-20 rounded-xl border border-slate-200 overflow-hidden bg-slate-100 shrink-0 hover:ring-2 hover:ring-blue-400 transition cursor-pointer"
                                            >
                                                <img
                                                    src={proofUrl}
                                                    alt="Down payment proof"
                                                    className="w-full h-full object-cover"
                                                />
                                            </button>
                                            <div className="text-xs space-y-1">
                                                <p className="font-bold text-slate-800">
                                                    Payment Receipt Uploaded
                                                </p>
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        setReceiptPreviewUrl(
                                                            proofUrl,
                                                        )
                                                    }
                                                    className="text-blue-600 font-semibold hover:underline cursor-pointer"
                                                >
                                                    View Full Proof
                                                </button>
                                            </div>
                                        </div>
                                    ) : (
                                        <p className="text-xs text-slate-400 pt-1">
                                            No receipt image uploaded.
                                        </p>
                                    )}

                                    {(ord.down_payment_reviewed_by_name ||
                                        isRejectedDp) && (
                                        <div
                                            className={`rounded-lg p-2.5 text-xs border ${
                                                isRejectedDp
                                                    ? "bg-rose-50 border-rose-200 text-rose-800"
                                                    : "bg-emerald-50 border-emerald-200 text-emerald-800"
                                            }`}
                                        >
                                            <span className="font-bold">
                                                {isRejectedDp
                                                    ? "Rejected"
                                                    : "Approved"}
                                                {ord.down_payment_reviewed_by_name
                                                    ? ` by ${ord.down_payment_reviewed_by_name}`
                                                    : ""}
                                            </span>
                                            {ord.down_payment_reviewed_at && (
                                                <span className="opacity-75">
                                                    {" "}
                                                    ·{" "}
                                                    {formatDateTime(
                                                        ord.down_payment_reviewed_at,
                                                    )}
                                                </span>
                                            )}
                                            {ord.down_payment_review_notes && (
                                                <p className="mt-0.5 font-medium">
                                                    Reason:{" "}
                                                    {
                                                        ord.down_payment_review_notes
                                                    }
                                                </p>
                                            )}
                                        </div>
                                    )}
                                </div>

                                {/* Modal Action Footer */}
                                <div className="flex flex-wrap items-center justify-between gap-2 pt-3 border-t border-slate-200">
                                    <button
                                        type="button"
                                        onClick={closeManageModal}
                                        disabled={submittingAction}
                                        className="btn-secondary btn-sm"
                                    >
                                        Close
                                    </button>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {ord.manager_receipt_url && (
                                            <a
                                                href={ord.manager_receipt_url}
                                                target="_blank"
                                                rel="noreferrer"
                                                className="btn-secondary btn-sm text-xs"
                                            >
                                                Official Receipt
                                            </a>
                                        )}

                                        {isAwaitingPickupOrDelivery &&
                                            onNavigate && (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        closeManageModal();
                                                        onNavigate("bookings");
                                                    }}
                                                    className="btn-secondary btn-sm text-xs"
                                                >
                                                    Open in Bookings
                                                </button>
                                            )}

                                        {isAwaitingInstall &&
                                            ep.scheduleUnitOrderInstallation && (
                                                <button
                                                    type="button"
                                                    onClick={() =>
                                                        openScheduleInstallModal(
                                                            ord,
                                                        )
                                                    }
                                                    className="btn-primary btn-sm text-xs"
                                                >
                                                    Schedule Deliver &amp;
                                                    Install
                                                </button>
                                            )}

                                        {canUndo && (
                                            <button
                                                type="button"
                                                disabled={submittingAction}
                                                onClick={() =>
                                                    setConfirmAction("undo")
                                                }
                                                className="px-3.5 py-1.5 rounded-lg text-xs font-bold border border-amber-300 bg-amber-50 text-amber-800 hover:bg-amber-100 disabled:opacity-50 transition cursor-pointer"
                                            >
                                                Undo
                                            </button>
                                        )}

                                        {isPendingDp &&
                                            ep.reviewUnitOrderDownPayment && (
                                                <>
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            submittingAction
                                                        }
                                                        onClick={() => {
                                                            setRejectReason("");
                                                            setConfirmAction(
                                                                "reject",
                                                            );
                                                        }}
                                                        className="px-3.5 py-1.5 rounded-lg text-xs font-bold border border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100 disabled:opacity-50 transition cursor-pointer"
                                                    >
                                                        Reject
                                                    </button>
                                                    <button
                                                        type="button"
                                                        disabled={
                                                            submittingAction
                                                        }
                                                        onClick={() =>
                                                            setConfirmAction(
                                                                "approve",
                                                            )
                                                        }
                                                        className="px-3.5 py-1.5 rounded-lg text-xs font-bold bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-50 transition cursor-pointer"
                                                    >
                                                        Approve DP
                                                    </button>
                                                </>
                                            )}
                                    </div>
                                </div>
                            </div>
                        );
                    })()}
            </Modal>

            {/* ── Confirmation Modal: Approve DP ── */}
            <Modal
                open={confirmAction === "approve" && Boolean(manageOrder)}
                onCancel={() => !submittingAction && setConfirmAction(null)}
                onConfirm={handleConfirmApproveDp}
                title="Confirm Approve DP"
                message={
                    manageOrder
                        ? `Approve ${formatCurrency(manageOrder.down_payment_amount)} (${manageOrder.payment_method || "Payment"}) for Order #${manageOrder.order_id} (${manageOrder.client_name})? This issues an Acknowledgment Receipt and unlocks customer fulfillment selection.`
                        : ""
                }
                confirmLabel={
                    submittingAction ? "Approving..." : "Confirm Approve"
                }
                cancelLabel="Cancel"
                confirmDisabled={submittingAction}
                cancelDisabled={submittingAction}
                maxWidth="md"
            />

            {/* ── Confirmation Modal: Reject DP ── */}
            <Modal
                open={confirmAction === "reject" && Boolean(manageOrder)}
                onCancel={() => !submittingAction && setConfirmAction(null)}
                onConfirm={handleConfirmRejectDp}
                title="Confirm Reject Down Payment"
                message={
                    manageOrder
                        ? `Reject down payment for Order #${manageOrder.order_id} (${manageOrder.client_name})? Customer will be notified to resubmit.`
                        : ""
                }
                confirmLabel={
                    submittingAction ? "Rejecting..." : "Confirm Reject"
                }
                cancelLabel="Cancel"
                variant="danger"
                confirmDisabled={
                    submittingAction || rejectReason.trim().length < 2
                }
                cancelDisabled={submittingAction}
                maxWidth="md"
            >
                <div className="space-y-1.5">
                    <label className="block text-xs font-semibold text-slate-700">
                        Reason <span className="text-rose-500">*</span>
                    </label>
                    <textarea
                        rows={3}
                        value={rejectReason}
                        onChange={(e) => setRejectReason(e.target.value)}
                        placeholder="e.g. Reference mismatch or unclear receipt"
                        className="input-field text-xs w-full"
                    />
                </div>
            </Modal>

            {/* ── Confirmation Modal: Undo Decision ── */}
            <Modal
                open={confirmAction === "undo" && Boolean(manageOrder)}
                onCancel={() => !submittingAction && setConfirmAction(null)}
                onConfirm={handleConfirmUndoReview}
                title="Confirm Undo"
                message={
                    manageOrder
                        ? `Revert Order #${manageOrder.order_id} back to Pending Down Payment Review?${
                              manageOrder.down_payment_status === "Approved"
                                  ? " Any issued down payment receipt will be voided."
                                  : ""
                          }`
                        : ""
                }
                confirmLabel={submittingAction ? "Undoing..." : "Confirm Undo"}
                cancelLabel="Cancel"
                variant="warning"
                confirmDisabled={submittingAction}
                cancelDisabled={submittingAction}
                maxWidth="md"
            />

            {/* ── Receipt Proof Preview Modal ── */}
            <Modal
                open={Boolean(receiptPreviewUrl)}
                onClose={() => setReceiptPreviewUrl(null)}
                onCancel={() => setReceiptPreviewUrl(null)}
                title="Down Payment Proof"
                maxWidth="lg"
                showFooter={false}
            >
                {receiptPreviewUrl && (
                    <div className="flex flex-col items-center gap-3">
                        <img
                            src={receiptPreviewUrl}
                            alt="Down payment receipt"
                            className="max-h-[70vh] w-auto rounded-lg border border-gray-200 object-contain"
                        />
                        <div className="flex items-center gap-3">
                            <a
                                href={receiptPreviewUrl}
                                target="_blank"
                                rel="noreferrer"
                                className="text-xs font-semibold text-blue-600 hover:underline"
                            >
                                Open Full Image
                            </a>
                            <button
                                type="button"
                                onClick={() => setReceiptPreviewUrl(null)}
                                className="btn-secondary btn-sm"
                            >
                                Close
                            </button>
                        </div>
                    </div>
                )}
            </Modal>

            {/* ── Schedule Deliver & Install Modal ── */}
            <Modal
                open={Boolean(scheduleOrder)}
                onClose={() => !scheduleSubmitting && setScheduleOrder(null)}
                onCancel={() => !scheduleSubmitting && setScheduleOrder(null)}
                title={
                    scheduleOrder
                        ? `Schedule Deliver & Install — Order #${scheduleOrder.order_id}`
                        : ""
                }
                message={
                    scheduleOrder
                        ? `${scheduleOrder.client_name} · ${scheduleOrder.brand} ${scheduleOrder.model || ""} (${scheduleOrder.horsepower} HP)`
                        : undefined
                }
                maxWidth="xl"
                showFooter={false}
            >
                {scheduleOrder &&
                    (() => {
                        const selectedDate = scheduleForm.scheduled_date;
                        const ocularLeadId =
                            scheduleOrder.ocular_lead_technician_id
                                ? Number(
                                      scheduleOrder.ocular_lead_technician_id,
                                  )
                                : null;
                        const leadTechObj = technicians.find(
                            (t) =>
                                Number(t.user_id) ===
                                Number(scheduleForm.lead_technician_id),
                        );
                        const leadUnavail = getTechUnavailableStatusOnDate(
                            leadTechObj,
                            selectedDate,
                        );
                        const selectedExtraIds = Array.isArray(
                            scheduleForm.additional_technician_ids,
                        )
                            ? scheduleForm.additional_technician_ids.map(String)
                            : [];
                        const additionalTechChoices = technicians.filter(
                            (t) =>
                                String(t.user_id) !==
                                    String(scheduleForm.lead_technician_id) &&
                                String(t.user_id) !==
                                    String(
                                        scheduleForm.assistant_technician_id,
                                    ),
                        );
                        const toggleAdditionalTech = (techId) => {
                            const key = String(techId);
                            setScheduleForm((p) => {
                                const cur = Array.isArray(
                                    p.additional_technician_ids,
                                )
                                    ? p.additional_technician_ids.map(String)
                                    : [];
                                const next = cur.includes(key)
                                    ? cur.filter((id) => id !== key)
                                    : [...cur, key];
                                return {
                                    ...p,
                                    additional_technician_ids: next,
                                };
                            });
                        };

                        return (
                            <form
                                onSubmit={handleSubmitScheduleInstall}
                                className="space-y-4"
                            >
                                <BookingCalendarPicker
                                    compact
                                    value={scheduleForm.scheduled_date}
                                    onChange={(ymd) =>
                                        setScheduleForm((p) => ({
                                            ...p,
                                            scheduled_date: ymd,
                                            additional_technician_ids: (
                                                p.additional_technician_ids ||
                                                []
                                            ).filter((id) => {
                                                const tObj = technicians.find(
                                                    (t) =>
                                                        String(t.user_id) ===
                                                        String(id),
                                                );
                                                return !getTechUnavailableStatusOnDate(
                                                    tObj,
                                                    ymd,
                                                );
                                            }),
                                        }))
                                    }
                                    scheduleConfig={scheduleConfig}
                                    minDate={getTodayLocalYmd()}
                                    onError={(msg) => addToast?.(msg, "error")}
                                />

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <label className="block text-xs font-semibold text-gray-700">
                                            Arrival Time{" "}
                                            <span className="text-red-500">
                                                *
                                            </span>
                                        </label>
                                        <select
                                            value={scheduleForm.preferred_time}
                                            onChange={(e) =>
                                                setScheduleForm((p) => ({
                                                    ...p,
                                                    preferred_time:
                                                        e.target.value,
                                                }))
                                            }
                                            className="input-field text-xs"
                                        >
                                            {scheduleSlots.allSlots.map(
                                                (slot) => (
                                                    <option
                                                        key={slot.id}
                                                        value={slot.time}
                                                    >
                                                        {slot.label} (
                                                        {slot.badge})
                                                    </option>
                                                ),
                                            )}
                                        </select>
                                    </div>

                                    <div className="space-y-1">
                                        <label className="block text-xs font-semibold text-gray-700">
                                            Delivery Fee (₱)
                                        </label>
                                        <input
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            value={scheduleForm.delivery_fee}
                                            onChange={(e) =>
                                                setScheduleForm((p) => ({
                                                    ...p,
                                                    delivery_fee:
                                                        e.target.value,
                                                }))
                                            }
                                            className="input-field text-xs"
                                        />
                                    </div>
                                </div>

                                <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <label className="block text-xs font-semibold text-gray-700">
                                            {ocularLeadId
                                                ? "Lead Technician (Ocular Tech)"
                                                : "Lead Technician"}{" "}
                                            <span className="text-red-500">
                                                *
                                            </span>
                                        </label>
                                        <select
                                            value={
                                                scheduleForm.lead_technician_id
                                            }
                                            onChange={(e) => {
                                                const nextLead = e.target.value;
                                                setScheduleForm((p) => ({
                                                    ...p,
                                                    lead_technician_id:
                                                        nextLead,
                                                    assistant_technician_id:
                                                        String(
                                                            p.assistant_technician_id,
                                                        ) === String(nextLead)
                                                            ? ""
                                                            : p.assistant_technician_id,
                                                    additional_technician_ids: (
                                                        p.additional_technician_ids ||
                                                        []
                                                    ).filter(
                                                        (id) =>
                                                            String(id) !==
                                                            String(nextLead),
                                                    ),
                                                    override_unavailable: false,
                                                    override_reason: "",
                                                }));
                                            }}
                                            className="input-field text-xs"
                                        >
                                            <option value="">
                                                Select Lead Technician
                                            </option>
                                            {technicians.map((t) => {
                                                const st =
                                                    getTechUnavailableStatusOnDate(
                                                        t,
                                                        selectedDate,
                                                    );
                                                const isOcular =
                                                    ocularLeadId &&
                                                    Number(t.user_id) ===
                                                        ocularLeadId;
                                                return (
                                                    <option
                                                        key={t.user_id}
                                                        value={t.user_id}
                                                        disabled={
                                                            Boolean(st) &&
                                                            !isOcular &&
                                                            !scheduleForm.override_unavailable
                                                        }
                                                    >
                                                        {t.full_name}
                                                        {isOcular
                                                            ? " ★ Ocular Tech"
                                                            : ""}
                                                        {st
                                                            ? ` (${st.status})`
                                                            : ""}
                                                    </option>
                                                );
                                            })}
                                        </select>
                                    </div>

                                    <div className="space-y-1">
                                        <label className="block text-xs font-semibold text-gray-700">
                                            Assistant Technician (Optional)
                                        </label>
                                        <select
                                            value={
                                                scheduleForm.assistant_technician_id
                                            }
                                            onChange={(e) => {
                                                const nextAsst = e.target.value;
                                                setScheduleForm((p) => ({
                                                    ...p,
                                                    assistant_technician_id:
                                                        nextAsst,
                                                    additional_technician_ids: (
                                                        p.additional_technician_ids ||
                                                        []
                                                    ).filter(
                                                        (id) =>
                                                            String(id) !==
                                                            String(nextAsst),
                                                    ),
                                                }));
                                            }}
                                            className="input-field text-xs"
                                        >
                                            <option value="">None</option>
                                            {technicians
                                                .filter(
                                                    (t) =>
                                                        String(t.user_id) !==
                                                        String(
                                                            scheduleForm.lead_technician_id,
                                                        ),
                                                )
                                                .map((t) => {
                                                    const st =
                                                        getTechUnavailableStatusOnDate(
                                                            t,
                                                            selectedDate,
                                                        );
                                                    return (
                                                        <option
                                                            key={t.user_id}
                                                            value={t.user_id}
                                                            disabled={Boolean(
                                                                st,
                                                            )}
                                                        >
                                                            {t.full_name}
                                                            {st
                                                                ? ` — ${st.status}`
                                                                : ""}
                                                        </option>
                                                    );
                                                })}
                                        </select>
                                    </div>
                                </div>

                                {additionalTechChoices.length > 0 && (
                                    <div className="space-y-1.5">
                                        <label className="block text-xs font-semibold text-gray-700">
                                            Additional Technicians (Optional)
                                            {selectedExtraIds.length > 0 && (
                                                <span className="ml-1.5 text-blue-600 font-bold">
                                                    · {selectedExtraIds.length}{" "}
                                                    selected
                                                </span>
                                            )}
                                        </label>
                                        <div className="flex flex-wrap gap-1.5">
                                            {additionalTechChoices.map((t) => {
                                                const st =
                                                    getTechUnavailableStatusOnDate(
                                                        t,
                                                        selectedDate,
                                                    );
                                                const isSelected =
                                                    selectedExtraIds.includes(
                                                        String(t.user_id),
                                                    );
                                                const isDisabled =
                                                    Boolean(st) && !isSelected;
                                                return (
                                                    <button
                                                        key={t.user_id}
                                                        type="button"
                                                        disabled={isDisabled}
                                                        onClick={() =>
                                                            toggleAdditionalTech(
                                                                t.user_id,
                                                            )
                                                        }
                                                        className={`px-2.5 py-1 rounded-lg text-xs font-semibold border transition ${
                                                            isSelected
                                                                ? "border-blue-600 bg-blue-50 text-blue-700 cursor-pointer"
                                                                : isDisabled
                                                                  ? "border-slate-200 bg-slate-50 text-slate-400 cursor-not-allowed"
                                                                  : "border-slate-300 bg-white text-slate-700 hover:border-blue-400 cursor-pointer"
                                                        }`}
                                                    >
                                                        {isSelected
                                                            ? "✓ "
                                                            : "+ "}
                                                        {t.full_name}
                                                        {st
                                                            ? ` (${st.status})`
                                                            : ""}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                {leadUnavail && (
                                    <div className="p-3 rounded-xl border border-amber-200 bg-amber-50 space-y-2 text-xs">
                                        <p className="font-semibold text-amber-900">
                                            {leadTechObj?.full_name} is marked{" "}
                                            <strong>
                                                {leadUnavail.status}
                                            </strong>{" "}
                                            on {selectedDate}. Select another
                                            technician/date or authorize
                                            override.
                                        </p>
                                        <label className="flex items-center gap-2 font-medium text-amber-950 cursor-pointer">
                                            <input
                                                type="checkbox"
                                                checked={
                                                    scheduleForm.override_unavailable
                                                }
                                                onChange={(e) =>
                                                    setScheduleForm((p) => ({
                                                        ...p,
                                                        override_unavailable:
                                                            e.target.checked,
                                                    }))
                                                }
                                                className="rounded border-amber-400 text-amber-600"
                                            />
                                            Authorize override
                                        </label>
                                        {scheduleForm.override_unavailable && (
                                            <input
                                                type="text"
                                                required
                                                value={
                                                    scheduleForm.override_reason
                                                }
                                                onChange={(e) =>
                                                    setScheduleForm((p) => ({
                                                        ...p,
                                                        override_reason:
                                                            e.target.value,
                                                    }))
                                                }
                                                placeholder="Brief override reason"
                                                className="input-field text-xs bg-white"
                                            />
                                        )}
                                    </div>
                                )}

                                <div className="space-y-1">
                                    <label className="block text-xs font-semibold text-gray-700">
                                        Notes (Optional)
                                    </label>
                                    <input
                                        type="text"
                                        value={scheduleForm.notes}
                                        onChange={(e) =>
                                            setScheduleForm((p) => ({
                                                ...p,
                                                notes: e.target.value,
                                            }))
                                        }
                                        placeholder="Delivery / site note"
                                        className="input-field text-xs"
                                    />
                                </div>

                                <div className="flex justify-end gap-2 pt-2 border-t border-gray-100">
                                    <button
                                        type="button"
                                        onClick={() => setScheduleOrder(null)}
                                        className="btn-secondary btn-sm"
                                    >
                                        Cancel
                                    </button>
                                    <button
                                        type="submit"
                                        disabled={scheduleSubmitting}
                                        className="btn-primary btn-sm disabled:opacity-50"
                                    >
                                        {scheduleSubmitting
                                            ? "Scheduling..."
                                            : "Confirm Schedule"}
                                    </button>
                                </div>
                            </form>
                        );
                    })()}
            </Modal>
        </div>
    );
}

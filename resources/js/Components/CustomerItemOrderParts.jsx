import { useEffect, useId, useRef, useState } from "react";
import StatusBadge from "./StatusBadge";
import ReceiptActionButton from "./ReceiptActionButton";
import GcashPaymentCard, { OFFICIAL_GCASH_NUMBER } from "./GcashPaymentCard";
import Modal from "./Modal";
import {
    CUSTOMER_ENDPOINTS,
    extractErrorMessage,
    formatCurrency,
    formatDateTime,
} from "../utils/superAdmin";

export const ITEM_CATEGORY_LABELS = {
    spare_part: "Spare Part",
    material: "Material",
    tool: "Tool",
};

export function canCancelItemReservation(order) {
    return (
        Boolean(order) &&
        ["material", "tool"].includes(order.item_category) &&
        order.order_status === "Ready for Pickup" &&
        Number(order.amount_paid || 0) <= 0 &&
        !order.stock_deducted &&
        !order.linked_booking_id
    );
}

export function formatItemOrderCountdown(deadlineIso, nowMs) {
    if (!deadlineIso) return "00:00";
    const secs = Math.max(0, Math.floor((new Date(deadlineIso).getTime() - nowMs) / 1000));
    const m = String(Math.floor(secs / 60)).padStart(2, "0");
    const s = String(secs % 60).padStart(2, "0");
    return `${m}:${s}`;
}

export function printItemOrderReceipt(order) {
    const win = window.open("", "_blank", "width=520,height=680");
    if (!win) return;
    win.document.write(`
        <html>
            <head>
                <title>Receipt ${order.receipt_reference_number || `#${order.order_id}`}</title>
                <style>
                    body { font-family: Arial, sans-serif; padding: 28px; color: #0f172a; }
                    .box { border: 1px solid #cbd5e1; border-radius: 12px; padding: 24px; max-width: 440px; margin: 0 auto; }
                    h2 { margin: 0 0 4px; font-size: 18px; }
                    .sub { color: #64748b; font-size: 12px; margin-bottom: 18px; }
                    .row { display: flex; justify-content: space-between; font-size: 13px; padding: 7px 0; border-bottom: 1px dashed #e2e8f0; }
                    .row strong { color: #0f172a; }
                    .total { font-size: 16px; font-weight: 800; color: #15803d; border-bottom: none; padding-top: 12px; }
                </style>
            </head>
            <body>
                <div class="box">
                    <h2>Cooling Tower Airconditioning Services</h2>
                    <div class="sub">Official Item Purchase Receipt</div>
                    <div class="row"><span>Reference No.</span><strong>${order.receipt_reference_number || "—"}</strong></div>
                    <div class="row"><span>Transaction Date</span><strong>${order.transaction_date_formatted || formatDateTime(order.transaction_date)}</strong></div>
                    <div class="row"><span>Confirmed By</span><strong>${order.confirmed_by_name || "Admin Assistant"}</strong></div>
                    <div class="row"><span>Item</span><strong>${order.item_name}</strong></div>
                    <div class="row"><span>Quantity</span><strong>${order.quantity} ${order.unit || "pc"}</strong></div>
                    <div class="row"><span>Unit Price</span><strong>${formatCurrency(order.unit_price)}</strong></div>
                    <div class="row total"><span>Total Paid</span><span>${formatCurrency(order.total_amount)}</span></div>
                </div>
                <script>window.onload = () => window.print();</script>
            </body>
        </html>
    `);
    win.document.close();
}

export function CustomerItemOrderCard({
    order,
    nowMs = Date.now(),
    fulfillmentSubmittingId = null,
    onSettle,
    onSelectFulfillment,
    onOpenReceipt,
    onCancelReservation,
    showCategoryTag = true,
}) {
    const isSparePart = order.item_category === "spare_part";
    const isPaymentIncomplete = order.order_status === "Payment Incomplete";
    const canChooseFulfillment =
        isSparePart &&
        order.payment_review_status === "Sufficient" &&
        order.order_status === "Awaiting Fulfillment Choice";
    const isCompleted = order.order_status === "Completed";
    const isCancelled = order.order_status === "Cancelled";
    const canCancel = canCancelItemReservation(order);
    const categoryLabel = ITEM_CATEGORY_LABELS[order.item_category] || "Item";

    return (
        <div className="bg-white rounded-2xl p-5 border border-[#E2E8F0] space-y-3.5 shadow-xs">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-100 pb-3.5">
                <div className="space-y-1 min-w-0">
                    <div className="flex items-center gap-2 flex-wrap">
                        <span className="text-xs font-extrabold text-blue-700 bg-blue-50 border border-blue-100 px-2 py-0.5 rounded-md">
                            Order #{order.order_id}
                        </span>
                        {showCategoryTag && (
                            <span className="text-[11px] font-bold text-slate-600 bg-slate-100 border border-slate-200/80 px-2 py-0.5 rounded-md">
                                {categoryLabel}
                            </span>
                        )}
                        <h3 className="text-sm sm:text-base font-extrabold text-[#0F172A] m-0">
                            {order.item_name}
                        </h3>
                        <StatusBadge status={order.order_status} />
                        {order.is_order_base && <StatusBadge status="Order Base" />}
                    </div>

                    <p className="text-xs text-slate-500 m-0">
                        Qty: <strong>{order.quantity} {order.unit}</strong> · Total:{" "}
                        <strong>{formatCurrency(order.total_amount)}</strong> · Paid:{" "}
                        <strong className="text-emerald-700">{formatCurrency(order.amount_paid)}</strong>
                        {order.remaining_balance > 0 && !isCancelled && (
                            <>
                                {" "}· Balance:{" "}
                                <strong className="text-amber-700">
                                    {formatCurrency(order.remaining_balance)}
                                </strong>
                            </>
                        )}
                    </p>
                </div>

                <div className="flex items-center gap-2 flex-wrap shrink-0">
                    {isPaymentIncomplete && onSettle && (
                        <button
                            type="button"
                            onClick={() => onSettle(order)}
                            className="px-3.5 py-2 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition cursor-pointer"
                        >
                            Settle Payment ({formatItemOrderCountdown(order.payment_deadline_at, nowMs)})
                        </button>
                    )}

                    {canCancel && onCancelReservation && (
                        <button
                            type="button"
                            onClick={() => onCancelReservation(order)}
                            className="px-3.5 py-1.5 rounded-xl border border-red-200 bg-white hover:bg-red-50 text-red-600 text-xs font-bold transition cursor-pointer"
                        >
                            Cancel Reservation
                        </button>
                    )}

                    {Array.isArray(order.receipts) && order.receipts.length > 0 ? (
                        <ReceiptActionButton receipts={order.receipts} />
                    ) : (
                        isCompleted &&
                        order.receipt_reference_number &&
                        onOpenReceipt && (
                            <button
                                type="button"
                                onClick={() => onOpenReceipt(order)}
                                className="px-3.5 py-2 rounded-xl border border-emerald-200 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold transition cursor-pointer"
                            >
                                Receipt
                            </button>
                        )
                    )}
                </div>
            </div>

            {isPaymentIncomplete && (
                <div className="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-950 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <strong>Payment Incomplete:</strong>{" "}
                        {order.payment_incomplete_reason || "Settle the 50% GCash down payment."}
                    </div>
                    <span className="font-mono font-extrabold text-red-700 shrink-0">
                        Expires in {formatItemOrderCountdown(order.payment_deadline_at, nowMs)}
                    </span>
                </div>
            )}

            {order.order_status === "Pending Payment Review" && (
                <div className="bg-slate-50 border border-slate-200 rounded-xl p-3 text-xs text-slate-600">
                    {isSparePart
                        ? "Pending payment review. Fulfillment options unlock once confirmed."
                        : "Pending payment review. Ready for pickup once confirmed."}
                </div>
            )}

            {canChooseFulfillment && onSelectFulfillment && (
                <div className="bg-blue-50/70 border border-blue-200 rounded-xl p-3.5 space-y-2.5">
                    <div className="text-xs font-bold text-blue-950">
                        Payment Confirmed — Choose Fulfillment
                    </div>
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <button
                            type="button"
                            disabled={fulfillmentSubmittingId === order.order_id}
                            onClick={() => onSelectFulfillment(order, "pickup")}
                            className="p-3 rounded-xl bg-white border border-slate-200 hover:border-blue-400 text-left transition cursor-pointer disabled:opacity-50"
                        >
                            <div className="text-xs font-extrabold text-slate-900">Store Pickup</div>
                            <p className="text-[11px] text-slate-500 mt-0.5 m-0">
                                Pick up in store and settle any balance on-site.
                            </p>
                        </button>

                        <button
                            type="button"
                            disabled={fulfillmentSubmittingId === order.order_id}
                            onClick={() => onSelectFulfillment(order, "delivery_replace")}
                            className="p-3 rounded-xl bg-white border border-blue-300 hover:border-blue-600 text-left transition cursor-pointer disabled:opacity-50"
                        >
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-xs font-extrabold text-blue-900">
                                    Deliver &amp; Replace
                                </span>
                                <span className="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">
                                    Free Booking
                                </span>
                            </div>
                            <p className="text-[11px] text-slate-600 mt-0.5 m-0">
                                Schedule technician replacement (₱0 booking fee).
                            </p>
                        </button>
                    </div>
                </div>
            )}

            {order.order_status === "Ready for Pickup" && (
                <div className="bg-emerald-50/70 border border-emerald-200 rounded-xl p-3 text-xs text-emerald-900 flex items-center justify-between flex-wrap gap-2">
                    <span>
                        <strong>Ready for Store Pickup</strong> ·{" "}
                        {order.remaining_balance > 0
                            ? `Balance on pickup: ${formatCurrency(order.remaining_balance)}`
                            : "Paid — ready for release at store"}
                    </span>
                </div>
            )}

            {order.linked_booking_id && (
                <div className="bg-blue-50/60 border border-blue-100 rounded-xl p-3 text-xs text-blue-900 flex items-center justify-between flex-wrap gap-2">
                    <span>
                        Replacement Booking <strong>#{order.linked_booking_id}</strong>
                        {order.linked_scheduled_date ? ` · ${order.linked_scheduled_date}` : ""}
                    </span>
                    {order.linked_booking_status && (
                        <StatusBadge status={order.linked_booking_status} />
                    )}
                </div>
            )}

            {isCancelled && (
                <div className="bg-red-50 border border-red-200 rounded-xl p-3 text-xs text-red-800">
                    {order.cancellation_reason || "Cancelled."}
                </div>
            )}
        </div>
    );
}

export function ItemOrderCancelDialog({ order, submitting, onConfirm, onClose }) {
    const dialogRef = useRef(null);
    const keepBtnRef = useRef(null);
    const titleId = useId();

    useEffect(() => {
        const dialog = dialogRef.current;
        if (!dialog) return;
        if (order && !dialog.open) {
            dialog.showModal();
            keepBtnRef.current?.focus();
        } else if (!order && dialog.open) {
            dialog.close();
        }
    }, [order]);

    return (
        <dialog
            ref={dialogRef}
            aria-labelledby={titleId}
            onCancel={(e) => {
                if (submitting) {
                    e.preventDefault();
                }
            }}
            onClose={(e) => {
                e.currentTarget.returnValue = "";
                if (!submitting) {
                    onClose?.();
                }
            }}
            className="w-[calc(100%-2rem)] max-w-md rounded-2xl border border-slate-200 bg-white p-0 shadow-2xl"
        >
            {order && (
                <div className="p-6 space-y-4">
                    <div className="flex items-start justify-between gap-3">
                        <h1 id={titleId} className="text-base font-extrabold text-slate-900 m-0">
                            Cancel Reservation
                        </h1>
                        <button
                            type="button"
                            aria-label="Close"
                            disabled={submitting}
                            onClick={() => onClose?.()}
                            className="text-slate-400 hover:text-slate-600 text-base leading-none cursor-pointer disabled:opacity-50"
                        >
                            ✕
                        </button>
                    </div>

                    <p className="text-xs text-slate-600 m-0 leading-relaxed">
                        Are you sure you want to cancel this store pickup reservation?
                    </p>

                    <div className="bg-slate-50 rounded-xl p-3.5 border border-slate-200 text-xs space-y-1">
                        <div className="font-bold text-slate-900">
                            Order #{order.order_id} · {order.item_name}
                        </div>
                        <div className="text-slate-500">
                            Qty: <strong className="text-slate-800">{order.quantity} {order.unit}</strong> · Total:{" "}
                            <strong className="text-slate-800">{formatCurrency(order.total_amount)}</strong>
                        </div>
                    </div>

                    <div className="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button
                            ref={keepBtnRef}
                            type="button"
                            autoFocus
                            disabled={submitting}
                            onClick={() => onClose?.()}
                            className="px-4 py-2 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 text-xs font-bold text-slate-700 cursor-pointer disabled:opacity-50"
                        >
                            Keep
                        </button>
                        <button
                            type="button"
                            disabled={submitting}
                            onClick={() => onConfirm?.(order)}
                            className="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-bold cursor-pointer disabled:opacity-50"
                        >
                            {submitting ? "Cancelling..." : "Cancel Reservation"}
                        </button>
                    </div>
                </div>
            )}
        </dialog>
    );
}

export function ItemOrderSettleModal({
    order,
    currentUser,
    gcashInfo,
    nowMs = Date.now(),
    addToast,
    onClose,
    onSettled,
}) {
    const [amount, setAmount] = useState("");
    const [refNumber, setRefNumber] = useState("");
    const [senderName, setSenderName] = useState("");
    const [senderNumber, setSenderNumber] = useState("");
    const [receiptFile, setReceiptFile] = useState(null);
    const [settling, setSettling] = useState(false);

    useEffect(() => {
        if (!order) return;
        const minNeeded = Math.max(Number(order.down_payment_amount || 0), Number(order.amount_paid || 0));
        setAmount(minNeeded.toFixed(2));
        setRefNumber("");
        setSenderName(order.sender_name || currentUser?.full_name || "");
        setSenderNumber(order.sender_number || currentUser?.contact_number || "");
        setReceiptFile(null);
    }, [order, currentUser]);

    const handleSubmit = async (e) => {
        e.preventDefault();
        if (!order || settling) return;
        const minDown = Number(order.down_payment_amount || 0);
        const total = Number(order.total_amount || 0);
        const numericPaid = Number(amount);

        if (!Number.isFinite(numericPaid) || numericPaid < minDown - 0.009 || numericPaid > total + 0.009) {
            addToast?.(
                `Enter a valid GCash payment between ${formatCurrency(minDown)} and ${formatCurrency(total)}.`,
                "error"
            );
            return;
        }
        if (refNumber.trim().length < 5 || refNumber.trim().length > 13) {
            addToast?.("Enter a valid GCash reference number (5–13 characters).", "error");
            return;
        }

        setSettling(true);
        const fd = new FormData();
        fd.append("amount_paid", numericPaid.toFixed(2));
        fd.append("reference_number", refNumber.trim());
        if (senderName.trim()) fd.append("sender_name", senderName.trim());
        if (senderNumber.trim()) fd.append("sender_number", senderNumber.trim());
        if (receiptFile) fd.append("receipt_image", receiptFile);

        try {
            const { data } = await window.axios.post(
                CUSTOMER_ENDPOINTS.completeItemOrderPayment(order.order_id),
                fd,
                { headers: { "Content-Type": "multipart/form-data" } }
            );
            addToast?.(data?.message || "Payment submitted!", "success");
            onClose?.();
            await onSettled?.();
        } catch (error) {
            addToast?.(extractErrorMessage(error, "Unable to settle payment."), "error");
            onSettled?.();
        } finally {
            setSettling(false);
        }
    };

    const effectiveGcash = gcashInfo || {
        account_number: OFFICIAL_GCASH_NUMBER,
        account_name: "Cooling Tower Airconditioning Services",
    };

    return (
        <Modal show={Boolean(order)} onClose={() => !settling && onClose?.()} maxWidth="md">
            {order && (
                <form onSubmit={handleSubmit} className="p-6 space-y-4">
                    <div className="flex items-start justify-between">
                        <div>
                            <h3 className="text-base font-extrabold text-slate-900">
                                Settle GCash Payment — Order #{order.order_id}
                            </h3>
                            <p className="text-xs text-red-700 font-bold mt-0.5">
                                Time remaining: {formatItemOrderCountdown(order.payment_deadline_at, nowMs)}
                            </p>
                        </div>
                        <button
                            type="button"
                            aria-label="Close"
                            onClick={() => !settling && onClose?.()}
                            className="text-slate-400 hover:text-slate-600 cursor-pointer"
                        >
                            ✕
                        </button>
                    </div>

                    {order.payment_incomplete_reason && (
                        <div className="bg-amber-50 border border-amber-200 rounded-xl p-3 text-xs text-amber-950">
                            {order.payment_incomplete_reason}
                        </div>
                    )}

                    <div className="bg-slate-50 rounded-xl p-3.5 border border-slate-200 text-xs space-y-1">
                        <div>
                            Item: <strong>{order.quantity}x {order.item_name}</strong>
                        </div>
                        <div>
                            Min. 50% Down Payment:{" "}
                            <strong>{formatCurrency(order.down_payment_amount)}</strong> (Total:{" "}
                            {formatCurrency(order.total_amount)})
                        </div>
                    </div>

                    <GcashPaymentCard
                        variant="light"
                        compact
                        accountNumber={effectiveGcash.account_number}
                        accountName={effectiveGcash.account_name}
                    />

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                            Total GCash Amount Paid <span className="text-red-500">*</span>
                        </label>
                        <input
                            type="number"
                            step="0.01"
                            min={order.down_payment_amount}
                            max={order.total_amount}
                            value={amount}
                            onChange={(e) => setAmount(e.target.value)}
                            required
                            className="w-full px-3.5 py-2 bg-white border border-slate-300 rounded-xl text-sm font-bold"
                        />
                    </div>

                    <div>
                        <label className="block text-xs font-bold text-slate-700 mb-1">
                            GCash Reference No. <span className="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            maxLength={13}
                            value={refNumber}
                            onChange={(e) =>
                                setRefNumber(e.target.value.replace(/[^0-9A-Za-z]/g, "").slice(0, 13))
                            }
                            required
                            className="w-full px-3.5 py-2 bg-white border border-slate-300 rounded-xl text-sm font-mono"
                        />
                    </div>

                    <div>
                        <label className="block text-xs text-slate-600 mb-1">Receipt Image</label>
                        <input
                            type="file"
                            accept="image/*"
                            onChange={(e) => setReceiptFile(e.target.files?.[0] || null)}
                            className="w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700"
                        />
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            onClick={() => onClose?.()}
                            disabled={settling}
                            className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                        >
                            Cancel
                        </button>
                        <button
                            type="submit"
                            disabled={settling}
                            className="px-5 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-bold cursor-pointer"
                        >
                            {settling ? "Submitting..." : "Submit Payment"}
                        </button>
                    </div>
                </form>
            )}
        </Modal>
    );
}

export function ItemOrderReceiptModal({ order, onClose }) {
    return (
        <Modal show={Boolean(order)} onClose={() => onClose?.()} maxWidth="sm">
            {order && (
                <div className="p-6 space-y-4">
                    <div className="flex items-start justify-between border-b border-slate-100 pb-3">
                        <div>
                            <span className="text-[10px] font-bold uppercase tracking-wider text-emerald-700">
                                Official Receipt
                            </span>
                            <h3 className="text-base font-extrabold text-slate-900 mt-0.5 font-mono">
                                {order.receipt_reference_number}
                            </h3>
                        </div>
                        <button
                            type="button"
                            aria-label="Close"
                            onClick={() => onClose?.()}
                            className="text-slate-400 hover:text-slate-600 cursor-pointer"
                        >
                            ✕
                        </button>
                    </div>

                    <div className="space-y-2 text-xs">
                        <div className="flex justify-between py-1.5 border-b border-dashed border-slate-200">
                            <span className="text-slate-500">Transaction Date</span>
                            <strong className="text-slate-900">
                                {order.transaction_date_formatted || formatDateTime(order.transaction_date)}
                            </strong>
                        </div>
                        <div className="flex justify-between py-1.5 border-b border-dashed border-slate-200">
                            <span className="text-slate-500">Confirmed By</span>
                            <strong className="text-slate-900">
                                {order.confirmed_by_name || "Admin Assistant"}
                            </strong>
                        </div>
                        <div className="flex justify-between py-1.5 border-b border-dashed border-slate-200">
                            <span className="text-slate-500">Item</span>
                            <strong className="text-slate-900">
                                {order.quantity}x {order.item_name}
                            </strong>
                        </div>
                        <div className="flex justify-between pt-2 text-sm">
                            <span className="font-bold text-slate-700">Total Paid</span>
                            <strong className="text-emerald-700 font-extrabold">
                                {formatCurrency(order.total_amount)}
                            </strong>
                        </div>
                    </div>

                    <div className="flex justify-end gap-2 pt-2">
                        <button
                            type="button"
                            onClick={() => onClose?.()}
                            className="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 cursor-pointer"
                        >
                            Close
                        </button>
                        <button
                            type="button"
                            onClick={() => printItemOrderReceipt(order)}
                            className="px-4 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-bold cursor-pointer"
                        >
                            Print Receipt
                        </button>
                    </div>
                </div>
            )}
        </Modal>
    );
}

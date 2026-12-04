import React from "react";

const STATUS_STYLES = {
    Active: {
        bg: "#ECFDF5",
        text: "#047857",
        border: "#A7F3D0",
        dot: "#10B981",
    },
    "Expiring Soon": {
        bg: "#FFFBEB",
        text: "#B45309",
        border: "#FDE68A",
        dot: "#F59E0B",
    },
    Expired: {
        bg: "#FEF2F2",
        text: "#B91C1C",
        border: "#FECACA",
        dot: "#EF4444",
    },
    Pending: {
        bg: "#EFF6FF",
        text: "#1D4ED8",
        border: "#BFDBFE",
        dot: "#3B82F6",
    },
    None: {
        bg: "#F1F5F9",
        text: "#64748B",
        border: "#E2E8F0",
        dot: "#94A3B8",
    },
    "Not Applicable": {
        bg: "#F1F5F9",
        text: "#64748B",
        border: "#E2E8F0",
        dot: "#94A3B8",
    },
};

export function WarrantyStatusPill({ status = "None", size = "sm" }) {
    const normalized = STATUS_STYLES[status] ? status : "None";
    const style = STATUS_STYLES[normalized];
    const label =
        normalized === "None" || normalized === "Not Applicable"
            ? "No Warranty / N/A"
            : normalized;

    return (
        <span
            style={{
                display: "inline-flex",
                alignItems: "center",
                gap: 5,
                padding: size === "xs" ? "2px 7px" : "3px 9px",
                borderRadius: 999,
                fontSize: size === "xs" ? 10 : 11,
                fontWeight: 700,
                background: style.bg,
                color: style.text,
                border: `1px solid ${style.border}`,
                whiteSpace: "nowrap",
            }}
        >
            <span
                style={{
                    width: 6,
                    height: 6,
                    borderRadius: "50%",
                    background: style.dot,
                    flexShrink: 0,
                }}
            />
            {label}
        </span>
    );
}

function formatDurationCompact(tier) {
    if (tier.duration_label) return tier.duration_label;
    const v = Number(tier.duration_value || 0);
    const u = String(tier.duration_unit || "months").toLowerCase();
    if (!v) return "";
    if (u === "days") return `${v}d`;
    if (u === "years") return `${v}y`;
    return `${v}m`;
}

/**
 * Conditional Multi-Tier Warranty display.
 * - Renders ONLY applicable tiers (no empty rows or N/A placeholders).
 * - Renders a single muted "No Warranty" badge when tiers is empty.
 */
export default function WarrantyTiersDisplay({
    tiers = [],
    compact = false,
}) {
    const list = Array.isArray(tiers)
        ? tiers.filter((t) => t && (t.label || t.type))
        : [];

    if (list.length === 0) {
        return <WarrantyStatusPill status="Not Applicable" size={compact ? "xs" : "sm"} />;
    }

    if (compact) {
        return (
            <div style={{ display: "flex", flexWrap: "wrap", gap: 4 }}>
                {list.map((tier, idx) => (
                    <span
                        key={`${tier.type || tier.label}-${idx}`}
                        title={
                            tier.expiry_full
                                ? `${tier.label}: ${tier.status} (Until ${tier.expiry_full})`
                                : `${tier.label}: ${formatDurationCompact(tier)}`
                        }
                        style={{
                            display: "inline-flex",
                            alignItems: "center",
                            gap: 4,
                            padding: "2px 7px",
                            borderRadius: 6,
                            fontSize: 11,
                            fontWeight: 600,
                            background: "#F8FAFC",
                            color: "#334155",
                            border: "1px solid #E2E8F0",
                            whiteSpace: "nowrap",
                        }}
                    >
                        <span>{formatDurationCompact(tier)}</span>
                        <span style={{ color: "#64748B", fontWeight: 500 }}>
                            {tier.label}
                        </span>
                    </span>
                ))}
            </div>
        );
    }

    return (
        <div style={{ display: "flex", flexDirection: "column", gap: 6 }}>
            {list.map((tier, idx) => {
                const status = tier.status || "Pending";
                const expiryText =
                    tier.expiry_short || formatDurationCompact(tier);
                const remText =
                    tier.remaining_ymd_label || tier.remaining_label || "";
                const noteText =
                    typeof tier.notes === "string" ? tier.notes.trim() : "";

                return (
                    <div
                        key={`${tier.type || tier.label}-${idx}`}
                        style={{
                            display: "flex",
                            alignItems: "center",
                            justifyContent: "space-between",
                            gap: 10,
                            padding: "8px 10px",
                            borderRadius: 10,
                            background: "#FFFFFF",
                            border: "1px solid #E2E8F0",
                            flexWrap: "wrap",
                        }}
                    >
                        <div style={{ minWidth: 0, flex: "1 1 160px" }}>
                            <div
                                style={{
                                    display: "flex",
                                    alignItems: "center",
                                    gap: 6,
                                    flexWrap: "wrap",
                                }}
                            >
                                <span
                                    style={{
                                        fontSize: 12,
                                        fontWeight: 700,
                                        color: "#0F172A",
                                    }}
                                >
                                    {tier.label}
                                </span>
                                <span
                                    style={{
                                        fontSize: 11,
                                        fontWeight: 600,
                                        color: "#64748B",
                                    }}
                                >
                                    ({formatDurationCompact(tier)})
                                </span>
                            </div>
                            {noteText && (
                                <p
                                    style={{
                                        fontSize: 11,
                                        color: "#64748B",
                                        margin: "2px 0 0",
                                    }}
                                >
                                    {noteText}
                                </p>
                            )}
                        </div>

                        <div
                            style={{
                                display: "flex",
                                alignItems: "center",
                                gap: 8,
                                flexShrink: 0,
                            }}
                        >
                            <span
                                style={{
                                    fontSize: 11,
                                    fontWeight: 600,
                                    color:
                                        status === "Expired"
                                            ? "#B91C1C"
                                            : "#475569",
                                    whiteSpace: "nowrap",
                                }}
                            >
                                {expiryText}
                                {remText &&
                                status !== "Expired" &&
                                status !== "Pending"
                                    ? ` · ${remText}`
                                    : ""}
                            </span>
                            <WarrantyStatusPill status={status} size="xs" />
                        </div>
                    </div>
                );
            })}
        </div>
    );
}

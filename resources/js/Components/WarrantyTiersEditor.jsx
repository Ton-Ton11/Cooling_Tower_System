import React from "react";
import { Plus, ShieldCheck, X } from "lucide-react";

export const WARRANTY_TIER_PRESETS = [
    {
        type: "outright_replacement",
        chipLabel: "7-Day Replacement",
        label: "Outright Replacement",
        duration_value: 7,
        duration_unit: "days",
    },
    {
        type: "parts_and_labor",
        chipLabel: "Parts & Labor",
        label: "Parts & Labor",
        duration_value: 1,
        duration_unit: "years",
    },
    {
        type: "parts_only",
        chipLabel: "Parts Only",
        label: "Parts Only",
        duration_value: 2,
        duration_unit: "years",
    },
    {
        type: "compressor_condenser",
        chipLabel: "Condenser/Compressor",
        label: "Compressor / Condenser",
        duration_value: 5,
        duration_unit: "years",
    },
];

export default function WarrantyTiersEditor({ value = [], onChange }) {
    const tiers = Array.isArray(value) ? value : [];

    const hasPreset = (presetType) =>
        tiers.some((t) => String(t.type || "").toLowerCase() === presetType);

    const togglePreset = (preset) => {
        if (hasPreset(preset.type)) {
            onChange(
                tiers.filter(
                    (t) => String(t.type || "").toLowerCase() !== preset.type
                )
            );
        } else {
            onChange([
                ...tiers,
                {
                    type: preset.type,
                    label: preset.label,
                    duration_value: preset.duration_value,
                    duration_unit: preset.duration_unit,
                    notes: "",
                },
            ]);
        }
    };

    const addCustomTier = () => {
        onChange([
            ...tiers,
            {
                type: `custom_${Date.now()}`,
                label: "",
                duration_value: 1,
                duration_unit: "years",
                notes: "",
            },
        ]);
    };

    const updateTier = (index, patch) => {
        const next = tiers.map((tier, i) =>
            i === index ? { ...tier, ...patch } : tier
        );
        onChange(next);
    };

    const removeTier = (index) => {
        onChange(tiers.filter((_, i) => i !== index));
    };

    return (
        <div
            style={{
                border: "1px solid #E2E8F0",
                borderRadius: 10,
                padding: 12,
                background: "#F8FAFC",
            }}
        >
            <div
                style={{
                    display: "flex",
                    alignItems: "center",
                    justifyContent: "space-between",
                    gap: 8,
                    marginBottom: 8,
                    flexWrap: "wrap",
                }}
            >
                <div style={{ display: "flex", alignItems: "center", gap: 6 }}>
                    <ShieldCheck size={14} color="#2563EB" />
                    <span
                        className="section-label"
                        style={{ margin: 0, color: "#1E2F5F" }}
                    >
                        Warranty Tiers
                    </span>
                    {tiers.length === 0 ? (
                        <span
                            style={{
                                fontSize: 11,
                                fontWeight: 600,
                                padding: "2px 8px",
                                borderRadius: 999,
                                background: "#E2E8F0",
                                color: "#475569",
                            }}
                        >
                            No Warranty
                        </span>
                    ) : (
                        <span
                            style={{
                                fontSize: 11,
                                fontWeight: 700,
                                padding: "2px 8px",
                                borderRadius: 999,
                                background: "#DBEAFE",
                                color: "#1D4ED8",
                            }}
                        >
                            {tiers.length} active
                        </span>
                    )}
                </div>
                <button
                    type="button"
                    onClick={addCustomTier}
                    style={{
                        display: "inline-flex",
                        alignItems: "center",
                        gap: 4,
                        fontSize: 11,
                        fontWeight: 700,
                        padding: "4px 9px",
                        borderRadius: 7,
                        border: "1px solid #BFDBFE",
                        background: "#EFF6FF",
                        color: "#1D4ED8",
                        cursor: "pointer",
                    }}
                >
                    <Plus size={12} /> Add Tier
                </button>
            </div>

            {/* Quick Preset Chips */}
            <div
                style={{
                    display: "flex",
                    flexWrap: "wrap",
                    gap: 6,
                    marginBottom: tiers.length > 0 ? 10 : 0,
                }}
            >
                {WARRANTY_TIER_PRESETS.map((preset) => {
                    const active = hasPreset(preset.type);
                    return (
                        <button
                            key={preset.type}
                            type="button"
                            onClick={() => togglePreset(preset)}
                            style={{
                                fontSize: 11,
                                fontWeight: 600,
                                padding: "4px 10px",
                                borderRadius: 999,
                                border: `1px solid ${
                                    active ? "#2563EB" : "#CBD5E1"
                                }`,
                                background: active ? "#2563EB" : "#FFFFFF",
                                color: active ? "#FFFFFF" : "#334155",
                                cursor: "pointer",
                                transition: "all 0.12s ease",
                            }}
                        >
                            {active ? "✓ " : "+ "}
                            {preset.chipLabel}
                        </button>
                    );
                })}
            </div>

            {/* Selected Tier Rows */}
            {tiers.length > 0 && (
                <div style={{ display: "flex", flexDirection: "column", gap: 8 }}>
                    {tiers.map((tier, idx) => (
                        <div
                            key={`${tier.type || "tier"}-${idx}`}
                            style={{
                                background: "#FFFFFF",
                                border: "1px solid #E2E8F0",
                                borderRadius: 8,
                                padding: 8,
                                display: "flex",
                                flexDirection: "column",
                                gap: 6,
                            }}
                        >
                            <div
                                style={{
                                    display: "grid",
                                    gridTemplateColumns:
                                        "minmax(0, 1.5fr) 74px 98px 28px",
                                    gap: 6,
                                    alignItems: "center",
                                }}
                            >
                                <input
                                    type="text"
                                    className="input-field"
                                    placeholder="Tier name (e.g. Parts & Labor)"
                                    value={tier.label || ""}
                                    onChange={(e) =>
                                        updateTier(idx, {
                                            label: e.target.value,
                                        })
                                    }
                                    style={{
                                        padding: "6px 8px",
                                        fontSize: 12,
                                        margin: 0,
                                    }}
                                />
                                <input
                                    type="number"
                                    min="1"
                                    max="1000"
                                    className="input-field"
                                    value={tier.duration_value ?? ""}
                                    onChange={(e) =>
                                        updateTier(idx, {
                                            duration_value:
                                                e.target.value === ""
                                                    ? ""
                                                    : Math.max(
                                                          1,
                                                          parseInt(
                                                              e.target.value,
                                                              10
                                                          ) || 1
                                                      ),
                                        })
                                    }
                                    style={{
                                        padding: "6px 8px",
                                        fontSize: 12,
                                        margin: 0,
                                    }}
                                />
                                <select
                                    className="input-field"
                                    value={tier.duration_unit || "years"}
                                    onChange={(e) =>
                                        updateTier(idx, {
                                            duration_unit: e.target.value,
                                        })
                                    }
                                    style={{
                                        padding: "6px 6px",
                                        fontSize: 12,
                                        margin: 0,
                                    }}
                                >
                                    <option value="days">Days</option>
                                    <option value="months">Months</option>
                                    <option value="years">Years</option>
                                </select>
                                <button
                                    type="button"
                                    title="Remove tier"
                                    onClick={() => removeTier(idx)}
                                    style={{
                                        width: 28,
                                        height: 28,
                                        borderRadius: 6,
                                        border: "1px solid #FECACA",
                                        background: "#FEF2F2",
                                        color: "#DC2626",
                                        display: "inline-flex",
                                        alignItems: "center",
                                        justifyContent: "center",
                                        cursor: "pointer",
                                    }}
                                >
                                    <X size={13} />
                                </button>
                            </div>
                            <input
                                type="text"
                                className="input-field"
                                placeholder="Notes (optional)"
                                value={tier.notes || ""}
                                onChange={(e) =>
                                    updateTier(idx, { notes: e.target.value })
                                }
                                style={{
                                    padding: "5px 8px",
                                    fontSize: 11,
                                    color: "#475569",
                                    background: "#F8FAFC",
                                    margin: 0,
                                }}
                            />
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

import { useCallback, useEffect, useMemo, useState } from "react";
import Modal from "./Modal";
import StatusBadge from "./StatusBadge";
import { extractErrorMessage } from "../utils/superAdmin";

const CATEGORY_TABS = [
    { key: "material", label: "Materials" },
    { key: "hand_tool", label: "Hand Tools" },
    { key: "power_tool", label: "Power Tools" },
];

const CATEGORY_LABELS = {
    material: "Materials",
    hand_tool: "Hand Tools",
    power_tool: "Power Tools",
};

export default function ChecklistTemplatesManager({
    endpoints,
    addToast,
    canEdit = true,
    onDataChanged,
}) {
    const [templates, setTemplates] = useState([]);
    const [services, setServices] = useState([]);
    const [unitTypes, setUnitTypes] = useState([]);
    const [workerInventory, setWorkerInventory] = useState([]);
    const [loading, setLoading] = useState(true);

    // Filters
    const [searchQuery, setSearchQuery] = useState("");
    const [serviceFilter, setServiceFilter] = useState("all");
    const [statusFilter, setStatusFilter] = useState("active"); // "active" | "archived" | "all"

    // Form modal state
    const [formOpen, setFormOpen] = useState(false);
    const [editingTemplate, setEditingTemplate] = useState(null);
    const [name, setName] = useState("");
    const [serviceId, setServiceId] = useState("");
    const [selectedUnitTypeIds, setSelectedUnitTypeIds] = useState([]);
    const [selectedItemsMap, setSelectedItemsMap] = useState({}); // { [itemId]: { quantity } }
    const [itemCategoryTab, setItemCategoryTab] = useState("material");
    const [itemSearch, setItemSearch] = useState("");

    // Confirmation modals
    const [confirmSaveOpen, setConfirmSaveOpen] = useState(false);
    const [saving, setSaving] = useState(false);
    const [viewTemplate, setViewTemplate] = useState(null);
    const [confirmAction, setConfirmAction] = useState(null); // { type: 'archive' | 'restore' | 'delete', template }
    const [actionBusy, setActionBusy] = useState(false);

    const fetchTemplates = useCallback(async (showLoader = true) => {
        if (!endpoints?.checklistTemplates) return;
        if (showLoader) setLoading(true);
        try {
            const { data } = await window.axios.get(endpoints.checklistTemplates);
            setTemplates(Array.isArray(data?.data) ? data.data : []);
            setServices(Array.isArray(data?.services) ? data.services : []);
            setUnitTypes(Array.isArray(data?.unit_types) ? data.unit_types : []);
            setWorkerInventory(Array.isArray(data?.worker_inventory) ? data.worker_inventory : []);
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to load checklist templates."), "error");
        } finally {
            setLoading(false);
        }
    }, [endpoints, addToast]);

    useEffect(() => {
        fetchTemplates();
    }, [fetchTemplates]);

    const filteredTemplates = useMemo(() => {
        const q = searchQuery.trim().toLowerCase();
        return templates.filter((t) => {
            if (statusFilter === "active" && !t.is_active) return false;
            if (statusFilter === "archived" && t.is_active) return false;
            if (serviceFilter !== "all" && String(t.service_id) !== String(serviceFilter)) {
                return false;
            }
            if (!q) return true;
            const hay = [
                t.name,
                t.service_name,
                ...(t.unit_types || []).map((ut) => `${ut.name} ${ut.code}`),
                ...(t.items || []).map((it) => it.item_name),
            ]
                .filter(Boolean)
                .join(" ")
                .toLowerCase();
            return hay.includes(q);
        });
    }, [templates, statusFilter, serviceFilter, searchQuery]);

    const openCreateModal = () => {
        setEditingTemplate(null);
        setName("");
        setServiceId(services[0]?.service_id ? String(services[0].service_id) : "");
        setSelectedUnitTypeIds([]);
        setSelectedItemsMap({});
        setItemCategoryTab("material");
        setItemSearch("");
        setConfirmSaveOpen(false);
        setFormOpen(true);
    };

    const openEditModal = (tpl) => {
        setEditingTemplate(tpl);
        setName(tpl.name || "");
        setServiceId(String(tpl.service_id || ""));
        setSelectedUnitTypeIds((tpl.unit_type_ids || []).map((id) => Number(id)));
        const nextMap = {};
        (tpl.items || []).forEach((it) => {
            if (it.is_available) {
                nextMap[it.inventory_item_id] = {
                    quantity: it.category === "power_tool" ? 1 : Math.min(Number(it.default_quantity || 1), Math.max(1, Number(it.quantity_on_hand || 1))),
                };
            }
        });
        setSelectedItemsMap(nextMap);
        setItemCategoryTab("material");
        setItemSearch("");
        setConfirmSaveOpen(false);
        setFormOpen(true);
    };

    const toggleUnitType = (utId) => {
        const idNum = Number(utId);
        setSelectedUnitTypeIds((prev) =>
            prev.includes(idNum) ? prev.filter((x) => x !== idNum) : [...prev, idNum]
        );
    };

    const toggleInventoryItem = (item) => {
        if (!item?.is_available) {
            addToast(`"${item?.item_name}" is ${item?.unavailable_reason || "unavailable"}.`, "error");
            return;
        }
        const id = Number(item.item_id);
        setSelectedItemsMap((prev) => {
            if (prev[id]) {
                const next = { ...prev };
                delete next[id];
                return next;
            }
            return {
                ...prev,
                [id]: { quantity: 1 },
            };
        });
    };

    const updateSelectedQty = (item, nextQty) => {
        const id = Number(item.item_id);
        if (item.category === "power_tool") return;
        const maxStock = Math.max(1, Number(item.quantity_on_hand || 1));
        const parsed = Math.max(1, Math.min(maxStock, parseInt(nextQty, 10) || 1));
        setSelectedItemsMap((prev) => ({
            ...prev,
            [id]: { quantity: parsed },
        }));
    };

    const inventoryByCategory = useMemo(() => {
        const q = itemSearch.trim().toLowerCase();
        const matches = (item) =>
            !q ||
            (item.item_name || "").toLowerCase().includes(q) ||
            (item.sub_category || "").toLowerCase().includes(q) ||
            (item.serial_number || "").toLowerCase().includes(q);

        return {
            material: workerInventory.filter((i) => i.category === "material" && matches(i)),
            hand_tool: workerInventory.filter((i) => i.category === "hand_tool" && matches(i)),
            power_tool: workerInventory.filter((i) => i.category === "power_tool" && matches(i)),
        };
    }, [workerInventory, itemSearch]);

    const selectedItemsDetailed = useMemo(() => {
        return Object.keys(selectedItemsMap)
            .map((idStr) => {
                const inv = workerInventory.find((i) => Number(i.item_id) === Number(idStr));
                if (!inv) return null;
                return {
                    ...inv,
                    default_quantity:
                        inv.category === "power_tool"
                            ? 1
                            : Number(selectedItemsMap[idStr]?.quantity || 1),
                };
            })
            .filter(Boolean);
    }, [selectedItemsMap, workerInventory]);

    const selectedByCategory = useMemo(() => ({
        material: selectedItemsDetailed.filter((i) => i.category === "material"),
        hand_tool: selectedItemsDetailed.filter((i) => i.category === "hand_tool"),
        power_tool: selectedItemsDetailed.filter((i) => i.category === "power_tool"),
    }), [selectedItemsDetailed]);

    const selectedServiceObj = useMemo(
        () => services.find((s) => String(s.service_id) === String(serviceId)) || null,
        [services, serviceId]
    );

    const selectedUnitTypeObjs = useMemo(
        () => unitTypes.filter((ut) => selectedUnitTypeIds.includes(Number(ut.id))),
        [unitTypes, selectedUnitTypeIds]
    );

    const handleRequestSaveConfirm = () => {
        if (!name.trim()) {
            addToast("Enter a template name.", "error");
            return;
        }
        if (!serviceId) {
            addToast("Select a service.", "error");
            return;
        }
        if (selectedUnitTypeIds.length === 0) {
            addToast("Select at least one AC unit type.", "error");
            return;
        }
        if (selectedItemsDetailed.length === 0) {
            addToast("Select at least one available worker inventory item.", "error");
            return;
        }
        setConfirmSaveOpen(true);
    };

    const handleConfirmSave = async () => {
        if (saving) return;
        setSaving(true);
        try {
            const payload = {
                name: name.trim(),
                service_id: Number(serviceId),
                unit_type_ids: selectedUnitTypeIds,
                items: selectedItemsDetailed.map((i) => ({
                    inventory_item_id: Number(i.item_id),
                    default_quantity: i.category === "power_tool" ? 1 : Number(i.default_quantity || 1),
                })),
            };

            if (editingTemplate) {
                const { data } = await window.axios.put(
                    endpoints.updateChecklistTemplate(editingTemplate.id),
                    payload
                );
                addToast(data?.message || "Template updated.");
            } else {
                const { data } = await window.axios.post(
                    endpoints.storeChecklistTemplate,
                    payload
                );
                addToast(data?.message || "Template created.");
            }

            setConfirmSaveOpen(false);
            setFormOpen(false);
            setEditingTemplate(null);
            await fetchTemplates(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Unable to save checklist template."), "error");
        } finally {
            setSaving(false);
        }
    };

    const handleConfirmRowAction = async () => {
        if (!confirmAction || actionBusy) return;
        setActionBusy(true);
        try {
            const { type, template } = confirmAction;
            if (type === "archive") {
                const { data } = await window.axios.patch(endpoints.archiveChecklistTemplate(template.id));
                addToast(data?.message || "Template archived.");
            } else if (type === "restore") {
                const { data } = await window.axios.patch(endpoints.restoreChecklistTemplate(template.id));
                addToast(data?.message || "Template restored.");
            } else if (type === "delete") {
                const { data } = await window.axios.delete(endpoints.deleteChecklistTemplate(template.id));
                addToast(data?.message || "Template deleted.");
            }
            setConfirmAction(null);
            await fetchTemplates(false);
            onDataChanged?.();
        } catch (error) {
            addToast(extractErrorMessage(error, "Action failed."), "error");
        } finally {
            setActionBusy(false);
        }
    };

    return (
        <div>
            {/* Toolbar */}
            <div
                style={{
                    display: "flex",
                    justifyContent: "space-between",
                    alignItems: "center",
                    gap: 12,
                    marginBottom: 16,
                    flexWrap: "wrap",
                }}
            >
                <div style={{ display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" }}>
                    <div className="tab-bar" style={{ margin: 0 }}>
                        {[
                            { id: "active", label: "Active", count: templates.filter((t) => t.is_active).length },
                            { id: "archived", label: "Archived", count: templates.filter((t) => !t.is_active).length },
                            { id: "all", label: "All", count: templates.length },
                        ].map((opt) => (
                            <button
                                key={opt.id}
                                type="button"
                                className={`tab-item ${statusFilter === opt.id ? "active" : ""}`}
                                onClick={() => setStatusFilter(opt.id)}
                            >
                                {opt.label}
                                <span
                                    style={{
                                        marginLeft: 6,
                                        fontSize: 10,
                                        color: statusFilter === opt.id ? "#3F7DFF" : "#9CA3AF",
                                        fontWeight: 600,
                                    }}
                                >
                                    {opt.count}
                                </span>
                            </button>
                        ))}
                    </div>

                    <select
                        className="input-field"
                        value={serviceFilter}
                        onChange={(e) => setServiceFilter(e.target.value)}
                        style={{ width: "auto", minWidth: 170, fontSize: 12.5, padding: "7px 10px" }}
                    >
                        <option value="all">All Services</option>
                        {services.map((s) => (
                            <option key={s.service_id} value={s.service_id}>
                                {s.service_name}
                            </option>
                        ))}
                    </select>
                </div>

                <div style={{ display: "flex", alignItems: "center", gap: 8, flexWrap: "wrap" }}>
                    <input
                        type="text"
                        className="input-field"
                        placeholder="Search templates..."
                        value={searchQuery}
                        onChange={(e) => setSearchQuery(e.target.value)}
                        style={{ width: 220, fontSize: 12.5, padding: "7px 12px" }}
                    />
                    {canEdit && (
                        <button
                            type="button"
                            className="btn-primary"
                            onClick={openCreateModal}
                            style={{ padding: "8px 14px", fontSize: 13 }}
                        >
                            + New Template
                        </button>
                    )}
                </div>
            </div>

            {/* Template List */}
            <div className="card" style={{ padding: 20 }}>
                {loading ? (
                    <div style={{ padding: 32, textAlign: "center", color: "#64748B", fontSize: 13 }}>
                        Loading templates...
                    </div>
                ) : filteredTemplates.length === 0 ? (
                    <div style={{ padding: 40, textAlign: "center", color: "#64748B" }}>
                        <div style={{ fontSize: 14, fontWeight: 600, color: "#1E2F5F" }}>
                            No checklist templates found
                        </div>
                        {canEdit && (
                            <button
                                type="button"
                                className="btn-primary"
                                onClick={openCreateModal}
                                style={{ marginTop: 12, padding: "7px 14px", fontSize: 12.5 }}
                            >
                                Create First Template
                            </button>
                        )}
                    </div>
                ) : (
                    <div style={{ display: "grid", gridTemplateColumns: "repeat(auto-fill, minmax(340px, 1fr))", gap: 14 }}>
                        {filteredTemplates.map((tpl) => (
                            <div
                                key={tpl.id}
                                style={{
                                    border: "1px solid #E2E8F0",
                                    borderRadius: 10,
                                    padding: 16,
                                    background: tpl.is_active ? "#FFFFFF" : "#F8FAFC",
                                    display: "flex",
                                    flexDirection: "column",
                                    justifyContent: "space-between",
                                    gap: 12,
                                }}
                            >
                                <div>
                                    <div style={{ display: "flex", justifyContent: "space-between", alignItems: "flex-start", gap: 8 }}>
                                        <div>
                                            <div style={{ fontSize: 14, fontWeight: 700, color: "#1E2F5F" }}>
                                                {tpl.name}
                                            </div>
                                            <div style={{ fontSize: 12, fontWeight: 600, color: "#2563EB", marginTop: 2 }}>
                                                {tpl.service_name}
                                            </div>
                                        </div>
                                        <StatusBadge status={tpl.is_active ? "Active" : "Archived"} />
                                    </div>

                                    {/* Stacked AC Unit Types */}
                                    <div style={{ display: "flex", flexWrap: "wrap", gap: 5, marginTop: 10 }}>
                                        {(tpl.unit_types || []).map((ut) => (
                                            <span
                                                key={ut.id}
                                                style={{
                                                    fontSize: 11,
                                                    fontWeight: 600,
                                                    padding: "2px 8px",
                                                    borderRadius: 999,
                                                    background: "#F1F5F9",
                                                    color: "#334155",
                                                    border: "1px solid #E2E8F0",
                                                }}
                                            >
                                                {ut.name}
                                            </span>
                                        ))}
                                    </div>

                                    {/* Category Counts */}
                                    <div
                                        style={{
                                            display: "flex",
                                            flexWrap: "wrap",
                                            gap: 6,
                                            marginTop: 12,
                                            fontSize: 11.5,
                                            fontWeight: 600,
                                        }}
                                    >
                                        <span style={{ padding: "3px 8px", borderRadius: 6, background: "#FEF3C7", color: "#92400E" }}>
                                            Materials: {tpl.materials_count}
                                        </span>
                                        <span style={{ padding: "3px 8px", borderRadius: 6, background: "#DBEAFE", color: "#1E40AF" }}>
                                            Hand Tools: {tpl.hand_tools_count}
                                        </span>
                                        <span style={{ padding: "3px 8px", borderRadius: 6, background: "#EDE9FE", color: "#5B21B6" }}>
                                            Power Tools: {tpl.power_tools_count}
                                        </span>
                                        {tpl.unavailable_items_count > 0 && (
                                            <span style={{ padding: "3px 8px", borderRadius: 6, background: "#FEE2E2", color: "#B91C1C" }}>
                                                {tpl.unavailable_items_count} unavailable
                                            </span>
                                        )}
                                    </div>
                                </div>

                                <div
                                    style={{
                                        display: "flex",
                                        justifyContent: "flex-end",
                                        gap: 6,
                                        paddingTop: 10,
                                        borderTop: "1px solid #F1F5F9",
                                    }}
                                >
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        style={{ padding: "5px 10px", fontSize: 12 }}
                                        onClick={() => setViewTemplate(tpl)}
                                    >
                                        View
                                    </button>
                                    {canEdit && (
                                        <>
                                            <button
                                                type="button"
                                                className="btn-secondary"
                                                style={{ padding: "5px 10px", fontSize: 12 }}
                                                onClick={() => openEditModal(tpl)}
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                className="btn-secondary"
                                                style={{ padding: "5px 10px", fontSize: 12 }}
                                                onClick={() =>
                                                    setConfirmAction({
                                                        type: tpl.is_active ? "archive" : "restore",
                                                        template: tpl,
                                                    })
                                                }
                                            >
                                                {tpl.is_active ? "Archive" : "Restore"}
                                            </button>
                                            <button
                                                type="button"
                                                className="btn-secondary"
                                                style={{ padding: "5px 10px", fontSize: 12, color: "#DC2626", borderColor: "#FECACA" }}
                                                onClick={() =>
                                                    setConfirmAction({
                                                        type: "delete",
                                                        template: tpl,
                                                    })
                                                }
                                            >
                                                Delete
                                            </button>
                                        </>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </div>

            {/* Create / Edit Template Modal */}
            <Modal
                open={formOpen}
                title={editingTemplate ? "Edit Checklist Template" : "Create Checklist Template"}
                confirmLabel={editingTemplate ? "Update Template" : "Create Template"}
                cancelLabel="Cancel"
                maxWidth={780}
                onConfirm={handleRequestSaveConfirm}
                onCancel={() => setFormOpen(false)}
            >
                <div style={{ display: "flex", flexDirection: "column", gap: 14 }}>
                    {/* Name & Service */}
                    <div style={{ display: "grid", gridTemplateColumns: "1fr 1fr", gap: 12 }}>
                        <div>
                            <label style={{ display: "block", fontSize: 11.5, fontWeight: 700, color: "#334155", marginBottom: 4 }}>
                                Template Name
                            </label>
                            <input
                                type="text"
                                className="input-field"
                                placeholder="e.g., Split & Window Cleaning Kit"
                                value={name}
                                onChange={(e) => setName(e.target.value)}
                                style={{ width: "100%", fontSize: 13 }}
                            />
                        </div>
                        <div>
                            <label style={{ display: "block", fontSize: 11.5, fontWeight: 700, color: "#334155", marginBottom: 4 }}>
                                Service
                            </label>
                            <select
                                className="input-field"
                                value={serviceId}
                                onChange={(e) => setServiceId(e.target.value)}
                                style={{ width: "100%", fontSize: 13 }}
                            >
                                <option value="">Select Service</option>
                                {services.map((s) => (
                                    <option key={s.service_id} value={s.service_id}>
                                        {s.service_name}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    {/* Stackable AC Unit Types */}
                    <div>
                        <div style={{ display: "flex", justifyContent: "space-between", alignItems: "center", marginBottom: 6 }}>
                            <label style={{ fontSize: 11.5, fontWeight: 700, color: "#334155" }}>
                                AC Unit Types
                            </label>
                            <span style={{ fontSize: 11, fontWeight: 600, color: "#2563EB" }}>
                                {selectedUnitTypeIds.length} selected
                            </span>
                        </div>
                        <div style={{ display: "flex", flexWrap: "wrap", gap: 6 }}>
                            {unitTypes.map((ut) => {
                                const active = selectedUnitTypeIds.includes(Number(ut.id));
                                return (
                                    <button
                                        key={ut.id}
                                        type="button"
                                        onClick={() => toggleUnitType(ut.id)}
                                        style={{
                                            padding: "6px 12px",
                                            borderRadius: 999,
                                            fontSize: 12,
                                            fontWeight: 600,
                                            border: "1px solid",
                                            borderColor: active ? "#2563EB" : "#CBD5E1",
                                            background: active ? "#2563EB" : "#FFFFFF",
                                            color: active ? "#FFFFFF" : "#334155",
                                            cursor: "pointer",
                                        }}
                                    >
                                        {active ? "✓ " : ""}{ut.name}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    {/* Worker Inventory Item Picker */}
                    <div style={{ border: "1px solid #E2E8F0", borderRadius: 10, overflow: "hidden" }}>
                        <div
                            style={{
                                display: "flex",
                                justifyContent: "space-between",
                                alignItems: "center",
                                gap: 10,
                                padding: "10px 12px",
                                background: "#F8FAFC",
                                borderBottom: "1px solid #E2E8F0",
                                flexWrap: "wrap",
                            }}
                        >
                            <div style={{ display: "flex", gap: 6 }}>
                                {CATEGORY_TABS.map((ct) => {
                                    const active = itemCategoryTab === ct.key;
                                    const selectedCount = selectedByCategory[ct.key]?.length || 0;
                                    return (
                                        <button
                                            key={ct.key}
                                            type="button"
                                            onClick={() => setItemCategoryTab(ct.key)}
                                            style={{
                                                padding: "5px 11px",
                                                borderRadius: 7,
                                                border: "1px solid",
                                                borderColor: active ? "#2563EB" : "#CBD5E1",
                                                background: active ? "#EFF6FF" : "#FFFFFF",
                                                color: active ? "#1D4ED8" : "#475569",
                                                fontSize: 12,
                                                fontWeight: 600,
                                                cursor: "pointer",
                                            }}
                                        >
                                            {ct.label}
                                            {selectedCount > 0 && (
                                                <span
                                                    style={{
                                                        marginLeft: 6,
                                                        padding: "1px 6px",
                                                        borderRadius: 999,
                                                        background: "#2563EB",
                                                        color: "#FFFFFF",
                                                        fontSize: 10,
                                                    }}
                                                >
                                                    {selectedCount}
                                                </span>
                                            )}
                                        </button>
                                    );
                                })}
                            </div>
                            <input
                                type="text"
                                className="input-field"
                                placeholder="Search worker inventory..."
                                value={itemSearch}
                                onChange={(e) => setItemSearch(e.target.value)}
                                style={{ width: 200, fontSize: 12, padding: "5px 10px" }}
                            />
                        </div>

                        <div style={{ maxHeight: 280, overflowY: "auto", padding: 10, display: "flex", flexDirection: "column", gap: 6 }}>
                            {(inventoryByCategory[itemCategoryTab] || []).length === 0 ? (
                                <div style={{ padding: 24, textAlign: "center", fontSize: 12.5, color: "#94A3B8" }}>
                                    No items in this category.
                                </div>
                            ) : (
                                (inventoryByCategory[itemCategoryTab] || []).map((item) => {
                                    const isSelected = Boolean(selectedItemsMap[item.item_id]);
                                    const disabled = !item.is_available;
                                    const qty = selectedItemsMap[item.item_id]?.quantity || 1;

                                    return (
                                        <div
                                            key={item.item_id}
                                            onClick={() => !disabled && toggleInventoryItem(item)}
                                            style={{
                                                display: "flex",
                                                justifyContent: "space-between",
                                                alignItems: "center",
                                                gap: 10,
                                                padding: "8px 12px",
                                                borderRadius: 8,
                                                border: "1px solid",
                                                borderColor: isSelected ? "#2563EB" : "#E2E8F0",
                                                background: disabled
                                                    ? "#F8FAFC"
                                                    : isSelected
                                                      ? "#EFF6FF"
                                                      : "#FFFFFF",
                                                opacity: disabled ? 0.55 : 1,
                                                cursor: disabled ? "not-allowed" : "pointer",
                                            }}
                                        >
                                            <div style={{ display: "flex", alignItems: "center", gap: 10, minWidth: 0 }}>
                                                <input
                                                    type="checkbox"
                                                    checked={isSelected}
                                                    disabled={disabled}
                                                    readOnly
                                                    style={{ width: 15, height: 15, accentColor: "#2563EB" }}
                                                />
                                                <div style={{ minWidth: 0 }}>
                                                    <div style={{ fontSize: 13, fontWeight: 600, color: "#1E2F5F" }}>
                                                        {item.item_name}
                                                        {item.serial_number && (
                                                            <span style={{ fontSize: 11, color: "#64748B", fontWeight: 500, marginLeft: 6 }}>
                                                                S/N: {item.serial_number}
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div style={{ fontSize: 11, color: "#64748B" }}>
                                                        {disabled ? (
                                                            <span style={{ color: "#DC2626", fontWeight: 600 }}>
                                                                {item.unavailable_reason || "Unavailable"}
                                                            </span>
                                                        ) : item.category === "power_tool" ? (
                                                            <span style={{ color: "#15803D", fontWeight: 600 }}>Available</span>
                                                        ) : (
                                                            <span>
                                                                Stock: <strong>{item.quantity_on_hand}</strong> {item.unit}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>

                                            {isSelected && !disabled && (
                                                <div
                                                    onClick={(e) => e.stopPropagation()}
                                                    style={{ display: "flex", alignItems: "center", gap: 4, flexShrink: 0 }}
                                                >
                                                    {item.category === "power_tool" ? (
                                                        <span style={{ fontSize: 11.5, fontWeight: 700, color: "#1D4ED8" }}>
                                                            1 {item.unit}
                                                        </span>
                                                    ) : (
                                                        <>
                                                            <button
                                                                type="button"
                                                                onClick={() => updateSelectedQty(item, qty - 1)}
                                                                disabled={qty <= 1}
                                                                style={{
                                                                    width: 24,
                                                                    height: 24,
                                                                    borderRadius: 5,
                                                                    border: "1px solid #CBD5E1",
                                                                    background: "#FFFFFF",
                                                                    fontWeight: 700,
                                                                    cursor: qty <= 1 ? "not-allowed" : "pointer",
                                                                }}
                                                            >
                                                                −
                                                            </button>
                                                            <input
                                                                type="number"
                                                                min={1}
                                                                max={item.quantity_on_hand}
                                                                value={qty}
                                                                onChange={(e) => updateSelectedQty(item, e.target.value)}
                                                                style={{
                                                                    width: 44,
                                                                    height: 24,
                                                                    textAlign: "center",
                                                                    fontSize: 12,
                                                                    fontWeight: 700,
                                                                    border: "1px solid #CBD5E1",
                                                                    borderRadius: 5,
                                                                }}
                                                            />
                                                            <button
                                                                type="button"
                                                                onClick={() => updateSelectedQty(item, qty + 1)}
                                                                disabled={qty >= item.quantity_on_hand}
                                                                style={{
                                                                    width: 24,
                                                                    height: 24,
                                                                    borderRadius: 5,
                                                                    border: "1px solid #CBD5E1",
                                                                    background: "#FFFFFF",
                                                                    fontWeight: 700,
                                                                    cursor: qty >= item.quantity_on_hand ? "not-allowed" : "pointer",
                                                                }}
                                                            >
                                                                +
                                                            </button>
                                                        </>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                    );
                                })
                            )}
                        </div>
                    </div>

                    {/* Compact Selection Summary Bar */}
                    <div
                        style={{
                            display: "flex",
                            justifyContent: "space-between",
                            alignItems: "center",
                            padding: "8px 12px",
                            background: "#F8FAFC",
                            borderRadius: 8,
                            border: "1px solid #E2E8F0",
                            fontSize: 12,
                            color: "#334155",
                        }}
                    >
                        <span>
                            Selected: <strong>{selectedItemsDetailed.length}</strong> items
                        </span>
                        <span style={{ color: "#64748B" }}>
                            Materials: {selectedByCategory.material.length} · Hand Tools: {selectedByCategory.hand_tool.length} · Power Tools: {selectedByCategory.power_tool.length}
                        </span>
                    </div>
                </div>
            </Modal>

            {/* Confirmation Modal before Creating / Updating Template */}
            <Modal
                open={confirmSaveOpen}
                title={editingTemplate ? "Confirm Template Update" : "Confirm Create Template"}
                confirmLabel={saving ? "Saving..." : editingTemplate ? "Confirm Update" : "Confirm Create"}
                cancelLabel="Back"
                confirmDisabled={saving}
                maxWidth={540}
                onConfirm={handleConfirmSave}
                onCancel={() => !saving && setConfirmSaveOpen(false)}
            >
                <div style={{ display: "flex", flexDirection: "column", gap: 12, fontSize: 13 }}>
                    <div
                        style={{
                            padding: "10px 12px",
                            background: "#F8FAFC",
                            border: "1px solid #E2E8F0",
                            borderRadius: 8,
                            display: "grid",
                            gridTemplateColumns: "1fr 1fr",
                            gap: 8,
                        }}
                    >
                        <div>
                            <div style={{ fontSize: 10.5, fontWeight: 700, color: "#64748B", textTransform: "uppercase" }}>Template</div>
                            <div style={{ fontWeight: 700, color: "#1E2F5F", marginTop: 2 }}>{name}</div>
                        </div>
                        <div>
                            <div style={{ fontSize: 10.5, fontWeight: 700, color: "#64748B", textTransform: "uppercase" }}>Service</div>
                            <div style={{ fontWeight: 700, color: "#2563EB", marginTop: 2 }}>{selectedServiceObj?.service_name || "—"}</div>
                        </div>
                    </div>

                    <div>
                        <div style={{ fontSize: 11, fontWeight: 700, color: "#64748B", textTransform: "uppercase", marginBottom: 4 }}>
                            AC Unit Types ({selectedUnitTypeObjs.length})
                        </div>
                        <div style={{ display: "flex", flexWrap: "wrap", gap: 5 }}>
                            {selectedUnitTypeObjs.map((ut) => (
                                <span
                                    key={ut.id}
                                    style={{
                                        fontSize: 11.5,
                                        fontWeight: 600,
                                        padding: "2px 9px",
                                        borderRadius: 999,
                                        background: "#EFF6FF",
                                        color: "#1D4ED8",
                                        border: "1px solid #BFDBFE",
                                    }}
                                >
                                    {ut.name}
                                </span>
                            ))}
                        </div>
                    </div>

                    <div>
                        <div style={{ fontSize: 11, fontWeight: 700, color: "#64748B", textTransform: "uppercase", marginBottom: 6 }}>
                            Included Items ({selectedItemsDetailed.length})
                        </div>
                        <div style={{ maxHeight: 200, overflowY: "auto", display: "flex", flexDirection: "column", gap: 8 }}>
                            {["material", "hand_tool", "power_tool"].map((cat) => {
                                const list = selectedByCategory[cat] || [];
                                if (list.length === 0) return null;
                                return (
                                    <div key={cat} style={{ border: "1px solid #E2E8F0", borderRadius: 8, padding: "8px 10px" }}>
                                        <div style={{ fontSize: 11, fontWeight: 700, color: "#475569", marginBottom: 4 }}>
                                            {CATEGORY_LABELS[cat]} ({list.length})
                                        </div>
                                        {list.map((it) => (
                                            <div key={it.item_id} style={{ display: "flex", justifyContent: "space-between", fontSize: 12, padding: "2px 0", color: "#1E293B" }}>
                                                <span>{it.item_name}</span>
                                                <strong>{it.default_quantity} {it.unit}</strong>
                                            </div>
                                        ))}
                                    </div>
                                );
                            })}
                        </div>
                    </div>
                </div>
            </Modal>

            {/* View Template Details Modal */}
            <Modal
                open={!!viewTemplate}
                title={viewTemplate?.name || "Template Details"}
                message={viewTemplate?.service_name || ""}
                confirmLabel="Close"
                cancelLabel={false}
                maxWidth={600}
                onConfirm={() => setViewTemplate(null)}
                onCancel={() => setViewTemplate(null)}
            >
                {viewTemplate && (
                    <div style={{ display: "flex", flexDirection: "column", gap: 12 }}>
                        <div style={{ display: "flex", flexWrap: "wrap", gap: 6 }}>
                            {(viewTemplate.unit_types || []).map((ut) => (
                                <span
                                    key={ut.id}
                                    style={{
                                        fontSize: 11.5,
                                        fontWeight: 600,
                                        padding: "3px 9px",
                                        borderRadius: 999,
                                        background: "#F1F5F9",
                                        color: "#334155",
                                    }}
                                >
                                    {ut.name}
                                </span>
                            ))}
                        </div>
                        {["material", "hand_tool", "power_tool"].map((cat) => {
                            const items = (viewTemplate.items || []).filter((i) => i.category === cat);
                            if (items.length === 0) return null;
                            return (
                                <div key={cat} style={{ border: "1px solid #E2E8F0", borderRadius: 8, padding: 10 }}>
                                    <div style={{ fontSize: 11.5, fontWeight: 700, color: "#1E2F5F", marginBottom: 6 }}>
                                        {CATEGORY_LABELS[cat]} ({items.length})
                                    </div>
                                    {items.map((it) => (
                                        <div
                                            key={it.id}
                                            style={{
                                                display: "flex",
                                                justifyContent: "space-between",
                                                alignItems: "center",
                                                fontSize: 12.5,
                                                padding: "4px 0",
                                                borderTop: "1px solid #F1F5F9",
                                            }}
                                        >
                                            <span>
                                                {it.item_name}
                                                {!it.is_available && (
                                                    <span style={{ marginLeft: 6, fontSize: 10.5, color: "#DC2626", fontWeight: 700 }}>
                                                        ({it.unavailable_reason})
                                                    </span>
                                                )}
                                            </span>
                                            <strong>{it.default_quantity} {it.unit}</strong>
                                        </div>
                                    ))}
                                </div>
                            );
                        })}
                    </div>
                )}
            </Modal>

            {/* Archive / Restore / Delete Confirmation Modal */}
            <Modal
                open={!!confirmAction}
                title={
                    confirmAction?.type === "delete"
                        ? "Delete Template"
                        : confirmAction?.type === "archive"
                          ? "Archive Template"
                          : "Restore Template"
                }
                message={
                    confirmAction?.type === "delete"
                        ? `Delete "${confirmAction?.template?.name}" permanently?`
                        : confirmAction?.type === "archive"
                          ? `Archive "${confirmAction?.template?.name}"? Technicians will no longer see it as recommended.`
                          : `Restore "${confirmAction?.template?.name}" to active templates?`
                }
                confirmLabel={
                    actionBusy
                        ? "Processing..."
                        : confirmAction?.type === "delete"
                          ? "Delete"
                          : confirmAction?.type === "archive"
                            ? "Archive"
                            : "Restore"
                }
                cancelLabel="Cancel"
                variant={confirmAction?.type === "delete" ? "danger" : "default"}
                confirmDisabled={actionBusy}
                onConfirm={handleConfirmRowAction}
                onCancel={() => !actionBusy && setConfirmAction(null)}
            />
        </div>
    );
}

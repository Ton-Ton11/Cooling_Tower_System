// utils/superAdmin.js

export const SUPER_ADMIN_ENDPOINTS = {
    dashboard: "/super-admin/dashboard/data",
    bookings: "/super-admin/bookings",
    approveBooking: (bookingId) => `/super-admin/bookings/${bookingId}/approve`,
    rescheduleBooking: (bookingId) => `/super-admin/bookings/${bookingId}/reschedule`,
    completeBooking: (bookingId) => `/super-admin/bookings/${bookingId}/complete`,
    confirmUnitOrder: (orderId) => `/super-admin/unit-orders/${orderId}/confirm`,
    unitOrders: "/super-admin/unit-orders",
    scheduleUnitOrderInstallation: (orderId) => `/super-admin/unit-orders/${orderId}/schedule-installation`,
    reviewUnitOrderDownPayment: (orderId) => `/super-admin/unit-orders/${orderId}/review-down-payment`,
    undoUnitOrderDownPaymentReview: (orderId) => `/super-admin/unit-orders/${orderId}/undo-down-payment-review`,
    invalidateTurnover: (bookingId) => `/super-admin/bookings/${bookingId}/invalidate-turnover`,
    reviewFailedBooking: (bookingId) => `/super-admin/bookings/${bookingId}/failed-booking/review`,
    reportBooking: (bookingId) => `/super-admin/bookings/${bookingId}/report`,
    disabledDates: "/super-admin/disabled-dates",
    storeDisabledDate: "/super-admin/disabled-dates",
    deleteDisabledDate: (id) => `/super-admin/disabled-dates/${id}`,
    staff: "/super-admin/staff",
    updateStaff: (userId) => `/super-admin/staff/${userId}`,
    deactivateStaff: (userId) => `/super-admin/staff/${userId}/deactivate`,
    reactivateStaff: (userId) => `/super-admin/staff/${userId}/reactivate`,
    archiveStaff: (userId) => `/super-admin/staff/${userId}/deactivate`,
    restoreStaff: (userId) => `/super-admin/staff/${userId}/reactivate`,
    businessCustomers: "/super-admin/customers/business",
    verifyBusinessCustomer: (userId) => `/super-admin/customers/${userId}/verify`,
    myCustomers: "/super-admin/my-customers",
    myCustomerDetail: (customerId) => `/super-admin/my-customers/${customerId}`,
    calendarSummary: "/super-admin/calendar-summary",
    updateForecastDate: (forecastId) => `/super-admin/calendar-summary/forecasts/${forecastId}`,
    calendarTechnicianStatus: "/super-admin/calendar-summary/technician-status",
    deleteCalendarTechnicianStatus: (id) => `/super-admin/calendar-summary/technician-status/${id}`,

    // Technician Teams
    teams: "/super-admin/teams",
    storeTeam: "/super-admin/teams",
    updateTeam: (id) => `/super-admin/teams/${id}`,
    deleteTeam: (id) => `/super-admin/teams/${id}`,
    archiveTeam: (id) => `/super-admin/teams/${id}/archive`,
    restoreTeam: (id) => `/super-admin/teams/${id}/restore`,
    forceDeleteTeam: (id) => `/super-admin/teams/${id}/force-delete`,
    availableTechnicians: "/super-admin/teams/available-technicians",
    addTeamMember: (teamId) => `/super-admin/teams/${teamId}/members`,
    removeTeamMember: (teamId, techId) => `/super-admin/teams/${teamId}/members/${techId}`,

    // Tool Checklists
    checklists: "/super-admin/checklists",
    partialApproveChecklist: (id) => `/super-admin/checklists/${id}/partial-approve`,
    approveChecklist: (id) => `/super-admin/checklists/${id}/approve`,
    updateChecklistItems: (id) => `/super-admin/checklists/${id}/items`,
    removeChecklistItems: (id) => `/super-admin/checklists/${id}/items`,
    updateToolStatus: (checklistId, itemId) => `/super-admin/checklists/${checklistId}/items/${itemId}/status`,
    updateChecklistBatchStatus: (checklistId) => `/super-admin/checklists/${checklistId}/items/batch-status`,
    returnChecklistMaterial: (checklistId, itemId) => `/super-admin/checklists/${checklistId}/items/${itemId}/return-material`,
    partialCompleteChecklist: (id) => `/super-admin/checklists/${id}/partial-complete`,
    completeChecklist: (id) => `/super-admin/checklists/${id}/complete`,
    undoCompleteChecklist: (id) => `/super-admin/checklists/${id}/undo-complete`,

    // Dynamic Checklist Templates
    checklistTemplates: "/super-admin/checklist-templates",
    storeChecklistTemplate: "/super-admin/checklist-templates",
    updateChecklistTemplate: (id) => `/super-admin/checklist-templates/${id}`,
    archiveChecklistTemplate: (id) => `/super-admin/checklist-templates/${id}/archive`,
    restoreChecklistTemplate: (id) => `/super-admin/checklist-templates/${id}/restore`,
    deleteChecklistTemplate: (id) => `/super-admin/checklist-templates/${id}`,
    bookingChecklistTemplates: (bookingId) => `/super-admin/bookings/${bookingId}/checklist-templates`,

    // Dynamic Roles
    roles: "/super-admin/roles",
    storeRole: "/super-admin/roles",
    updateRole: (roleId) => `/super-admin/roles/${roleId}`,
    deleteRole: (roleId) => `/super-admin/roles/${roleId}`,
    
    // Legacy inventory endpoints (keep for backward compatibility)
    inventory: "/super-admin/inventory-items",
    updateInventory: (itemId) => `/super-admin/inventory-items/${itemId}`,
    deleteInventory: (itemId) => `/super-admin/inventory-items/${itemId}`,
    
    // NEW: Enhanced inventory endpoints for MaterialsTools component
    inventoryEnhanced: "/super-admin/inventory",
    inventoryGrouped: "/super-admin/inventory/grouped",
    updateInventoryEnhanced: (itemId) => `/super-admin/inventory/${itemId}`,
    deleteInventoryEnhanced: (itemId) => `/super-admin/inventory/${itemId}`,
    archiveInventory: (itemId) => `/super-admin/inventory/${itemId}/archive`,
    restoreInventory: (itemId) => `/super-admin/inventory/${itemId}/restore`,

    // Inventory Checkout & Usage Tracking
    checkoutInventory: "/super-admin/inventory/checkout",
    returnInventory: "/super-admin/inventory/return",
    inventoryCheckouts: "/super-admin/inventory/checkouts",
    inventoryCheckoutOptions: "/super-admin/inventory/checkout-options",
    sellInventoryItem: (itemId) => `/super-admin/inventory/${itemId}/sell`,
    inventoryCustomers: "/super-admin/inventory/customers",

    // Inventory Sub-folders
    inventoryFolders: "/super-admin/inventory/folders",
    storeInventoryFolder: "/super-admin/inventory/folders",
    updateInventoryFolder: (id) => `/super-admin/inventory/folders/${id}`,
    deleteInventoryFolder: (id) => `/super-admin/inventory/folders/${id}`,
    
    acUnits: "/super-admin/ac-units",
    updateAcUnit: (acUnitId) => `/super-admin/ac-units/${acUnitId}`,
    deleteAcUnit: (acUnitId) => `/super-admin/ac-units/${acUnitId}`,

    // Ocular Inspections & Recommendations
    ocularInspections: "/super-admin/ocular-inspections",
    storeOcularRoom: (bookingId) => `/super-admin/ocular-inspections/${bookingId}/rooms`,
    updateOcularRoom: (bookingId, roomId) => `/super-admin/ocular-inspections/${bookingId}/rooms/${roomId}`,
    deleteOcularRoom: (bookingId, roomId) => `/super-admin/ocular-inspections/${bookingId}/rooms/${roomId}`,
    storeOcularRecommendation: (bookingId) => `/super-admin/ocular-inspections/${bookingId}/recommendations`,
    updateOcularRecommendation: (bookingId, recId) => `/super-admin/ocular-inspections/${bookingId}/recommendations/${recId}`,
    deleteOcularRecommendation: (bookingId, recId) => `/super-admin/ocular-inspections/${bookingId}/recommendations/${recId}`,
    submitOcularToCustomer: (bookingId) => `/super-admin/ocular-inspections/${bookingId}/submit`,

    // Spare Parts endpoints
    spareParts: "/super-admin/spare-parts",
    updateSparePart: (itemId) => `/super-admin/spare-parts/${itemId}`,
    deleteSparePart: (itemId) => `/super-admin/spare-parts/${itemId}`,

    salesRecords: "/super-admin/sales-records",
    receipts: "/super-admin/receipts",
    receiptPrint: (receiptId) => `/super-admin/receipts/${receiptId}/print`,
    receiptPdf: (receiptId) => `/super-admin/receipts/${receiptId}/pdf`,
    requestReceiptVoid: (receiptId) => `/super-admin/receipts/${receiptId}/request-void`,
    approveReceiptVoid: (receiptId) => `/super-admin/receipts/${receiptId}/approve-void`,
    documents: "/super-admin/documents",
    nextDocumentNumber: (type) => `/super-admin/documents/next-number?type=${encodeURIComponent(type)}`,
    documentCustomers: "/super-admin/documents/customers",
    showDocument: (docId) => `/super-admin/documents/${docId}`,
    updateDocument: (docId) => `/super-admin/documents/${docId}`,
    deleteDocument: (docId) => `/super-admin/documents/${docId}`,
    downloadDocumentPdf: (docId) => `/super-admin/documents/${docId}/pdf`,
    printDocument: (docId) => `/super-admin/documents/${docId}/print`,
    announcements: "/super-admin/announcements",
    updateAnnouncement: (announcementId) =>
        `/super-admin/announcements/${announcementId}`,
    deleteAnnouncement: (announcementId) =>
        `/super-admin/announcements/${announcementId}`,
    activityLogs: "/super-admin/activity-logs",
    performance: "/super-admin/performance",

    // Customer Problem Reports & Support Chat
    customerReports: "/super-admin/customer-reports",
    updateCustomerReport: (id) => `/super-admin/customer-reports/${id}`,
    customerChatThreads: "/super-admin/customer-chat/threads",
    sendCustomerChatMessage: (customerId) => `/super-admin/customer-chat/threads/${customerId}/messages`,
    markCustomerChatRead: (customerId) => `/super-admin/customer-chat/threads/${customerId}/read`,

    // Catalog Management endpoints
    catalog: "/super-admin/catalog",
    catalogSettings: "/super-admin/catalog/settings",
    updateCatalogSettings: "/super-admin/catalog/settings",
    storeService: "/super-admin/catalog/services",
    updateService: (id) => `/super-admin/catalog/services/${id}`,
    toggleService: (id) => `/super-admin/catalog/services/${id}/toggle`,
    deleteService: (id) => `/super-admin/catalog/services/${id}`,
    archiveService: (id) => `/super-admin/catalog/services/${id}/archive`,
    restoreService: (id) => `/super-admin/catalog/services/${id}/restore`,
    forceDeleteService: (id) => `/super-admin/catalog/services/${id}/force-delete`,

    storeUnitType: "/super-admin/catalog/unit-types",
    updateUnitType: (id) => `/super-admin/catalog/unit-types/${id}`,
    toggleUnitType: (id) => `/super-admin/catalog/unit-types/${id}/toggle`,
    deleteUnitType: (id) => `/super-admin/catalog/unit-types/${id}`,
    archiveUnitType: (id) => `/super-admin/catalog/unit-types/${id}/archive`,
    restoreUnitType: (id) => `/super-admin/catalog/unit-types/${id}/restore`,
    forceDeleteUnitType: (id) => `/super-admin/catalog/unit-types/${id}/force-delete`,

    storeBrand: "/super-admin/catalog/brands",
    updateBrand: (id) => `/super-admin/catalog/brands/${id}`,
    toggleBrand: (id) => `/super-admin/catalog/brands/${id}/toggle`,
    deleteBrand: (id) => `/super-admin/catalog/brands/${id}`,
    archiveBrand: (id) => `/super-admin/catalog/brands/${id}/archive`,
    restoreBrand: (id) => `/super-admin/catalog/brands/${id}/restore`,
    forceDeleteBrand: (id) => `/super-admin/catalog/brands/${id}/force-delete`,
};

// ── Manager Endpoints ────────────────────────────────────────────────────────
export const MANAGER_ENDPOINTS = {
    dashboard: "/manager/dashboard/data",
    bookings: "/manager/bookings",
    approveBooking: (bookingId) => `/manager/bookings/${bookingId}/approve`,
    rescheduleBooking: (bookingId) => `/manager/bookings/${bookingId}/reschedule`,
    completeBooking: (bookingId) => `/manager/bookings/${bookingId}/complete`,
    confirmUnitOrder: (orderId) => `/manager/unit-orders/${orderId}/confirm`,
    unitOrders: "/manager/unit-orders",
    scheduleUnitOrderInstallation: (orderId) => `/manager/unit-orders/${orderId}/schedule-installation`,
    reviewUnitOrderDownPayment: (orderId) => `/manager/unit-orders/${orderId}/review-down-payment`,
    undoUnitOrderDownPaymentReview: (orderId) => `/manager/unit-orders/${orderId}/undo-down-payment-review`,
    ocularInspections: "/manager/ocular-inspections",
    invalidateTurnover: (bookingId) => `/manager/bookings/${bookingId}/invalidate-turnover`,
    reviewFailedBooking: (bookingId) => `/manager/bookings/${bookingId}/failed-booking/review`,
    reportBooking: (bookingId) => `/manager/bookings/${bookingId}/report`,
    businessCustomers: "/manager/customers/business",
    verifyBusinessCustomer: (userId) => `/manager/customers/${userId}/verify`,
    myCustomers: "/manager/my-customers",
    myCustomerDetail: (customerId) => `/manager/my-customers/${customerId}`,
    calendarSummary: "/manager/calendar-summary",
    updateForecastDate: (forecastId) => `/manager/calendar-summary/forecasts/${forecastId}`,
    calendarTechnicianStatus: "/manager/calendar-summary/technician-status",
    deleteCalendarTechnicianStatus: (id) => `/manager/calendar-summary/technician-status/${id}`,
    disabledDates: "/manager/disabled-dates",
    storeDisabledDate: "/manager/disabled-dates",
    deleteDisabledDate: (id) => `/manager/disabled-dates/${id}`,
    teams: "/manager/teams",
    archiveTeam: (id) => `/manager/teams/${id}/archive`,
    restoreTeam: (id) => `/manager/teams/${id}/restore`,
    announcements: "/manager/announcements",
    deleteAnnouncement: (id) => `/manager/announcements/${id}`,
    performance: "/manager/performance",
    salesRecords: "/manager/sales-records",
    receipts: "/manager/receipts",
    receiptPrint: (receiptId) => `/manager/receipts/${receiptId}/print`,
    receiptPdf: (receiptId) => `/manager/receipts/${receiptId}/pdf`,
    requestReceiptVoid: (receiptId) => `/manager/receipts/${receiptId}/request-void`,
    approveReceiptVoid: (receiptId) => `/manager/receipts/${receiptId}/approve-void`,
    documents: "/manager/documents",
    nextDocumentNumber: (type) => `/manager/documents/next-number?type=${encodeURIComponent(type)}`,
    documentCustomers: "/manager/documents/customers",
    showDocument: (docId) => `/manager/documents/${docId}`,
    updateDocument: (docId) => `/manager/documents/${docId}`,
    downloadDocumentPdf: (docId) => `/manager/documents/${docId}/pdf`,
    printDocument: (docId) => `/manager/documents/${docId}/print`,

    // Tool Checklists (Stage 2 Review & Final Approval)
    checklists: "/manager/checklists",
    approveChecklist: (id) => `/manager/checklists/${id}/approve`,
    updateChecklistItems: (id) => `/manager/checklists/${id}/items`,
    removeChecklistItems: (id) => `/manager/checklists/${id}/items`,
    updateToolStatus: (checklistId, itemId) => `/manager/checklists/${checklistId}/items/${itemId}/status`,
    updateChecklistBatchStatus: (checklistId) => `/manager/checklists/${checklistId}/items/batch-status`,
    returnChecklistMaterial: (checklistId, itemId) => `/manager/checklists/${checklistId}/items/${itemId}/return-material`,
    completeChecklist: (id) => `/manager/checklists/${id}/complete`,
    undoCompleteChecklist: (id) => `/manager/checklists/${id}/undo-complete`,
    checklistTemplates: "/manager/checklist-templates",

    // Customer Problem Reports & Support Chat
    customerReports: "/manager/customer-reports",
    updateCustomerReport: (id) => `/manager/customer-reports/${id}`,
    customerChatThreads: "/manager/customer-chat/threads",
    sendCustomerChatMessage: (customerId) => `/manager/customer-chat/threads/${customerId}/messages`,
    markCustomerChatRead: (customerId) => `/manager/customer-chat/threads/${customerId}/read`,

    // Catalog Management endpoints
    catalog: "/manager/catalog",
    catalogSettings: "/manager/catalog/settings",
    updateCatalogSettings: "/manager/catalog/settings",
    storeService: "/manager/catalog/services",
    updateService: (id) => `/manager/catalog/services/${id}`,
    toggleService: (id) => `/manager/catalog/services/${id}/toggle`,
    deleteService: (id) => `/manager/catalog/services/${id}`,
    archiveService: (id) => `/manager/catalog/services/${id}/archive`,
    restoreService: (id) => `/manager/catalog/services/${id}/restore`,

    storeUnitType: "/manager/catalog/unit-types",
    updateUnitType: (id) => `/manager/catalog/unit-types/${id}`,
    toggleUnitType: (id) => `/manager/catalog/unit-types/${id}/toggle`,
    deleteUnitType: (id) => `/manager/catalog/unit-types/${id}`,
    archiveUnitType: (id) => `/manager/catalog/unit-types/${id}/archive`,
    restoreUnitType: (id) => `/manager/catalog/unit-types/${id}/restore`,

    storeBrand: "/manager/catalog/brands",
    updateBrand: (id) => `/manager/catalog/brands/${id}`,
    toggleBrand: (id) => `/manager/catalog/brands/${id}/toggle`,
    deleteBrand: (id) => `/manager/catalog/brands/${id}`,
    archiveBrand: (id) => `/manager/catalog/brands/${id}/archive`,
    restoreBrand: (id) => `/manager/catalog/brands/${id}/restore`,
};

// ── Admin Assistant Endpoints ────────────────────────────────────────────────
export const ADMIN_ASSISTANT_ENDPOINTS = {
    dashboard: "/admin-assistant/dashboard/data",
    bookings: "/admin-assistant/bookings",
    approveBooking: (bookingId) => `/admin-assistant/bookings/${bookingId}/approve`,
    rescheduleBooking: (bookingId) => `/admin-assistant/bookings/${bookingId}/reschedule`,
    confirmUnitOrder: (orderId) => `/admin-assistant/unit-orders/${orderId}/confirm`,
    unitOrders: "/admin-assistant/unit-orders",
    scheduleUnitOrderInstallation: (orderId) => `/admin-assistant/unit-orders/${orderId}/schedule-installation`,
    reviewUnitOrderDownPayment: (orderId) => `/admin-assistant/unit-orders/${orderId}/review-down-payment`,
    undoUnitOrderDownPaymentReview: (orderId) => `/admin-assistant/unit-orders/${orderId}/undo-down-payment-review`,
    disabledDates: "/admin-assistant/disabled-dates",
    staff: "/admin-assistant/staff",
    updateStaff: (userId) => `/admin-assistant/staff/${userId}`,
    deactivateStaff: (userId) => `/admin-assistant/staff/${userId}/deactivate`,
    reactivateStaff: (userId) => `/admin-assistant/staff/${userId}/reactivate`,
    archiveStaff: (userId) => `/admin-assistant/staff/${userId}/deactivate`,
    restoreStaff: (userId) => `/admin-assistant/staff/${userId}/reactivate`,
    businessCustomers: "/admin-assistant/customers/business",
    verifyBusinessCustomer: (userId) => `/admin-assistant/customers/${userId}/verify`,
    myCustomers: "/admin-assistant/my-customers",
    myCustomerDetail: (customerId) => `/admin-assistant/my-customers/${customerId}`,
    calendarSummary: "/admin-assistant/calendar-summary",
    updateForecastDate: (forecastId) => `/admin-assistant/calendar-summary/forecasts/${forecastId}`,

    // Dynamic Roles
    roles: "/admin-assistant/roles",
    storeRole: "/admin-assistant/roles",
    updateRole: (roleId) => `/admin-assistant/roles/${roleId}`,
    deleteRole: (roleId) => `/admin-assistant/roles/${roleId}`,

    inventory: "/admin-assistant/inventory",
    updateInventory: (itemId) => `/admin-assistant/inventory/${itemId}`,
    deleteInventory: (itemId) => `/admin-assistant/inventory/${itemId}`,
    inventoryEnhanced: "/admin-assistant/inventory",
    inventoryGrouped: "/admin-assistant/inventory/grouped",
    storeInventoryEnhanced: "/admin-assistant/inventory",
    updateInventoryEnhanced: (itemId) => `/admin-assistant/inventory/${itemId}`,
    deleteInventoryEnhanced: (itemId) => `/admin-assistant/inventory/${itemId}`,
    archiveInventory: (itemId) => `/admin-assistant/inventory/${itemId}/archive`,
    restoreInventory: (itemId) => `/admin-assistant/inventory/${itemId}/restore`,

    inventoryFolders: "/admin-assistant/inventory/folders",
    storeInventoryFolder: "/admin-assistant/inventory/folders",
    updateInventoryFolder: (id) => `/admin-assistant/inventory/folders/${id}`,
    deleteInventoryFolder: (id) => `/admin-assistant/inventory/folders/${id}`,

    acUnits: "/admin-assistant/ac-units",
    updateAcUnit: (id) => `/admin-assistant/ac-units/${id}`,
    deleteAcUnit: (id) => `/admin-assistant/ac-units/${id}`,

    // Ocular Inspections & Tools-Only Checklists
    ocularInspections: "/admin-assistant/ocular-inspections",
    storeOcularRoom: (bookingId) => `/admin-assistant/ocular-inspections/${bookingId}/rooms`,
    updateOcularRoom: (bookingId, roomId) => `/admin-assistant/ocular-inspections/${bookingId}/rooms/${roomId}`,
    deleteOcularRoom: (bookingId, roomId) => `/admin-assistant/ocular-inspections/${bookingId}/rooms/${roomId}`,
    storeOcularRecommendation: (bookingId) => `/admin-assistant/ocular-inspections/${bookingId}/recommendations`,
    updateOcularRecommendation: (bookingId, recId) => `/admin-assistant/ocular-inspections/${bookingId}/recommendations/${recId}`,
    deleteOcularRecommendation: (bookingId, recId) => `/admin-assistant/ocular-inspections/${bookingId}/recommendations/${recId}`,
    submitOcularToCustomer: (bookingId) => `/admin-assistant/ocular-inspections/${bookingId}/submit`,
    checklists: "/admin-assistant/checklists",
    checklistApprovals: "/admin-assistant/checklist-approvals",
    storeChecklist: "/admin-assistant/checklists",
    updateChecklist: (id) => `/admin-assistant/checklists/${id}`,
    approveChecklist: (id) => `/admin-assistant/checklists/${id}/approve`,
    updateChecklistItems: (id) => `/admin-assistant/checklists/${id}/items`,
    removeChecklistItems: (id) => `/admin-assistant/checklists/${id}/items`,
    updateChecklistItemStatus: (checklistId, itemId) => `/admin-assistant/checklists/${checklistId}/items/${itemId}/status`,
    updateToolStatus: (checklistId, itemId) => `/admin-assistant/checklists/${checklistId}/items/${itemId}/status`,
    updateChecklistBatchStatus: (checklistId) => `/admin-assistant/checklists/${checklistId}/items/batch-status`,
    returnChecklistMaterial: (checklistId, itemId) => `/admin-assistant/checklists/${checklistId}/items/${itemId}/return-material`,
    completeChecklist: (id) => `/admin-assistant/checklists/${id}/complete`,
    undoCompleteChecklist: (id) => `/admin-assistant/checklists/${id}/undo-complete`,
    availableCatalog: "/admin-assistant/available-catalog",
    checklistTemplates: "/admin-assistant/checklist-templates",
    bookingChecklistTemplates: (bookingId) => `/admin-assistant/bookings/${bookingId}/checklist-templates`,
    spareParts: "/admin-assistant/spare-parts",
    updateSparePart: (id) => `/admin-assistant/spare-parts/${id}`,
    deleteSparePart: (id) => `/admin-assistant/spare-parts/${id}`,
    itemOrders: "/admin-assistant/item-orders",
    reviewItemOrderPayment: (orderId) => `/admin-assistant/item-orders/${orderId}/review-payment`,
    confirmItemOrderPickup: (orderId) => `/admin-assistant/item-orders/${orderId}/confirm-pickup`,
    checkoutInventory: "/admin-assistant/inventory/checkout",
    returnInventory: "/admin-assistant/inventory/return",
    inventoryCheckouts: "/admin-assistant/inventory/checkouts",
    inventoryCheckoutOptions: "/admin-assistant/inventory/checkout-options",
    sellInventoryItem: (itemId) => `/admin-assistant/inventory/${itemId}/sell`,
    inventoryCustomers: "/admin-assistant/inventory/customers",
    salesRecords: "/admin-assistant/sales-records",
    receipts: "/admin-assistant/receipts",
    receiptPrint: (receiptId) => `/admin-assistant/receipts/${receiptId}/print`,
    receiptPdf: (receiptId) => `/admin-assistant/receipts/${receiptId}/pdf`,
    requestReceiptVoid: (receiptId) => `/admin-assistant/receipts/${receiptId}/request-void`,
    documents: "/admin-assistant/documents",
    nextDocumentNumber: (type) => `/admin-assistant/documents/next-number?type=${encodeURIComponent(type)}`,
    documentCustomers: "/admin-assistant/documents/customers",
    showDocument: (docId) => `/admin-assistant/documents/${docId}`,
    updateDocument: (docId) => `/admin-assistant/documents/${docId}`,
    downloadDocumentPdf: (docId) => `/admin-assistant/documents/${docId}/pdf`,
    printDocument: (docId) => `/admin-assistant/documents/${docId}/print`,
    announcements: "/admin-assistant/announcements",
    deleteAnnouncement: (id) => `/admin-assistant/announcements/${id}`,

    // Catalog Management endpoints
    catalog: "/admin-assistant/catalog",
    catalogSettings: "/admin-assistant/catalog/settings",
    updateCatalogSettings: "/admin-assistant/catalog/settings",
    storeService: "/admin-assistant/catalog/services",
    updateService: (id) => `/admin-assistant/catalog/services/${id}`,
    toggleService: (id) => `/admin-assistant/catalog/services/${id}/toggle`,
    deleteService: (id) => `/admin-assistant/catalog/services/${id}`,
    archiveService: (id) => `/admin-assistant/catalog/services/${id}/archive`,
    restoreService: (id) => `/admin-assistant/catalog/services/${id}/restore`,

    storeUnitType: "/admin-assistant/catalog/unit-types",
    updateUnitType: (id) => `/admin-assistant/catalog/unit-types/${id}`,
    toggleUnitType: (id) => `/admin-assistant/catalog/unit-types/${id}/toggle`,
    deleteUnitType: (id) => `/admin-assistant/catalog/unit-types/${id}`,
    archiveUnitType: (id) => `/admin-assistant/catalog/unit-types/${id}/archive`,
    restoreUnitType: (id) => `/admin-assistant/catalog/unit-types/${id}/restore`,

    storeBrand: "/admin-assistant/catalog/brands",
    updateBrand: (id) => `/admin-assistant/catalog/brands/${id}`,
    toggleBrand: (id) => `/admin-assistant/catalog/brands/${id}/toggle`,
    deleteBrand: (id) => `/admin-assistant/catalog/brands/${id}`,
    archiveBrand: (id) => `/admin-assistant/catalog/brands/${id}/archive`,
    restoreBrand: (id) => `/admin-assistant/catalog/brands/${id}/restore`,
};

// ── Tools Man Endpoints ──────────────────────────────────────────────────────
export const TOOLS_MAN_ENDPOINTS = {
    dashboard: "/tools-man/dashboard/data",
    inventory: "/tools-man/inventory",
    updateInventory: (id) => `/tools-man/inventory/${id}`,
    deleteInventory: (id) => `/tools-man/inventory/${id}`,
    inventoryEnhanced: "/tools-man/inventory",
    inventoryGrouped: "/tools-man/inventory",
    updateInventoryEnhanced: (id) => `/tools-man/inventory/${id}`,
    deleteInventoryEnhanced: (id) => `/tools-man/inventory/${id}`,
    archiveInventory: (id) => `/tools-man/inventory/${id}/archive`,
    restoreInventory: (id) => `/tools-man/inventory/${id}/restore`,

    // Tool Checklists Management
    checklists: "/tools-man/checklists",
    partialApproveChecklist: (id) => `/tools-man/checklists/${id}/partial-approve`,
    approveChecklist: (id) => `/tools-man/checklists/${id}/approve`,
    updateChecklistItems: (id) => `/tools-man/checklists/${id}/items`,
    removeChecklistItems: (id) => `/tools-man/checklists/${id}/items`,
    updateToolStatus: (checklistId, itemId) => `/tools-man/checklists/${checklistId}/items/${itemId}/status`,
    updateChecklistBatchStatus: (checklistId) => `/tools-man/checklists/${checklistId}/items/batch-status`,
    returnChecklistMaterial: (checklistId, itemId) => `/tools-man/checklists/${checklistId}/items/${itemId}/return-material`,
    partialCompleteChecklist: (id) => `/tools-man/checklists/${id}/partial-complete`,
    completeChecklist: (id) => `/tools-man/checklists/${id}/complete`,
    undoCompleteChecklist: (id) => `/tools-man/checklists/${id}/undo-complete`,

    // Dynamic Checklist Templates
    checklistTemplates: "/tools-man/checklist-templates",
    storeChecklistTemplate: "/tools-man/checklist-templates",
    updateChecklistTemplate: (id) => `/tools-man/checklist-templates/${id}`,
    archiveChecklistTemplate: (id) => `/tools-man/checklist-templates/${id}/archive`,
    restoreChecklistTemplate: (id) => `/tools-man/checklist-templates/${id}/restore`,
    deleteChecklistTemplate: (id) => `/tools-man/checklist-templates/${id}`,

    // Inventory Checkout & Usage Tracking
    checkoutInventory: "/tools-man/inventory/checkout",
    returnInventory: "/tools-man/inventory/return",
    inventoryCheckouts: "/tools-man/inventory/checkouts",
    inventoryCheckoutOptions: "/tools-man/inventory/checkout-options",
    sellInventoryItem: (itemId) => `/tools-man/inventory/${itemId}/sell`,
    inventoryCustomers: "/tools-man/inventory/customers",

    // Inventory Sub-folders
    inventoryFolders: "/tools-man/inventory/folders",
    storeInventoryFolder: "/tools-man/inventory/folders",
    updateInventoryFolder: (id) => `/tools-man/inventory/folders/${id}`,
    deleteInventoryFolder: (id) => `/tools-man/inventory/folders/${id}`,

    spareParts: "/tools-man/spare-parts",
    updateSparePart: (id) => `/tools-man/spare-parts/${id}`,
    deleteSparePart: (id) => `/tools-man/spare-parts/${id}`,
    announcements: "/tools-man/announcements",
    deleteAnnouncement: (id) => `/tools-man/announcements/${id}`,
    myCustomers: "/tools-man/my-customers",
    myCustomerDetail: (customerId) => `/tools-man/my-customers/${customerId}`,
};

// ── Technician Endpoints ─────────────────────────────────────────────────────
export const TECHNICIAN_ENDPOINTS = {
    dashboard: "/technician/dashboard/data",
    bookings: "/technician/bookings",
    startJob: (bookingId) => `/technician/bookings/${bookingId}/start`,
    completeJob: (bookingId) => `/technician/bookings/${bookingId}/complete`,
    reportFailedBooking: (bookingId) => `/technician/bookings/${bookingId}/failed-booking`,
    submitOcularResult: (bookingId) => `/technician/bookings/${bookingId}/ocular-result`,
    logMaterial: (bookingId) => `/technician/bookings/${bookingId}/materials`,
    materialsList: "/technician/materials-list",
    myTools: "/technician/my-tools",
    checklists: "/technician/checklists",
    storeChecklist: "/technician/checklists",
    updateChecklist: (id) => `/technician/checklists/${id}`,
    removeChecklistItems: (id) => `/technician/checklists/${id}/items`,
    updateChecklistItemStatus: (checklistId, itemId) => `/technician/checklists/${checklistId}/items/${itemId}/status`,
    updateChecklistBatchStatus: (checklistId) => `/technician/checklists/${checklistId}/items/batch-status`,
    returnChecklistMaterial: (checklistId, itemId) => `/technician/checklists/${checklistId}/items/${itemId}/return-material`,
    availableCatalog: "/technician/available-catalog",
    bookingChecklistTemplates: (bookingId) => `/technician/bookings/${bookingId}/checklist-templates`,
    announcements: "/technician/announcements",
    performance: "/technician/performance",
    myCustomers: "/technician/my-customers",
    myCustomerDetail: (customerId) => `/technician/my-customers/${customerId}`,
    calendarSummary: "/technician/calendar-summary",
    updateForecastDate: (forecastId) => `/technician/calendar-summary/forecasts/${forecastId}`,
};

// ── Head Technician Endpoints ────────────────────────────────────────────────
export const HEAD_TECHNICIAN_ENDPOINTS = {
    dashboard: "/head-technician/dashboard/data",
    teams: "/head-technician/teams",
    storeTeam: "/head-technician/teams",
    updateTeam: (id) => `/head-technician/teams/${id}`,
    deleteTeam: (id) => `/head-technician/teams/${id}`,
    archiveTeam: (id) => `/head-technician/teams/${id}/archive`,
    restoreTeam: (id) => `/head-technician/teams/${id}/restore`,
    availableTechnicians: "/head-technician/teams/available-technicians",
    addTeamMember: (teamId) => `/head-technician/teams/${teamId}/members`,
    removeTeamMember: (teamId, techId) => `/head-technician/teams/${teamId}/members/${techId}`,
    bookings: "/head-technician/bookings",
    startJob: (bookingId) => `/head-technician/bookings/${bookingId}/start`,
    completeJob: (bookingId) => `/head-technician/bookings/${bookingId}/complete`,
    reportFailedBooking: (bookingId) => `/head-technician/bookings/${bookingId}/failed-booking`,
    submitOcularResult: (bookingId) => `/head-technician/bookings/${bookingId}/ocular-result`,
    logMaterial: (bookingId) => `/head-technician/bookings/${bookingId}/materials`,
    materialsList: "/head-technician/materials-list",
    myTools: "/head-technician/my-tools",
    checklists: "/head-technician/checklists",
    storeChecklist: "/head-technician/checklists",
    updateChecklist: (id) => `/head-technician/checklists/${id}`,
    removeChecklistItems: (id) => `/head-technician/checklists/${id}/items`,
    updateChecklistItemStatus: (checklistId, itemId) => `/head-technician/checklists/${checklistId}/items/${itemId}/status`,
    updateChecklistBatchStatus: (checklistId) => `/head-technician/checklists/${checklistId}/items/batch-status`,
    returnChecklistMaterial: (checklistId, itemId) => `/head-technician/checklists/${checklistId}/items/${itemId}/return-material`,
    availableCatalog: "/head-technician/available-catalog",
    bookingChecklistTemplates: (bookingId) => `/head-technician/bookings/${bookingId}/checklist-templates`,
    announcements: "/head-technician/announcements",
    performance: "/head-technician/performance",
    myCustomers: "/head-technician/my-customers",
    myCustomerDetail: (customerId) => `/head-technician/my-customers/${customerId}`,
    calendarSummary: "/head-technician/calendar-summary",
    updateForecastDate: (forecastId) => `/head-technician/calendar-summary/forecasts/${forecastId}`,
};

// ── Customer Endpoints ───────────────────────────────────────────────────────
export const CUSTOMER_ENDPOINTS = {
    dashboard: "/customer/dashboard/data",
    services: "/customer/services",
    catalog: "/customer/catalog",
    bookings: "/customer/bookings",
    storeBooking: "/customer/bookings",
    rescheduleBooking: (bookingId) => `/customer/bookings/${bookingId}/reschedule`,
    completePayment: (bookingId) => `/customer/bookings/${bookingId}/complete-payment`,
    cancelBooking: (bookingId) => `/customer/bookings/${bookingId}/cancel`,
    respondQuotation: (bookingId) => `/customer/bookings/${bookingId}/quotation-response`,
    storeAcUnitOrder: (bookingId) => `/customer/bookings/${bookingId}/ac-unit-order`,
    unitOrders: "/customer/unit-orders",
    resubmitUnitOrderDownPayment: (orderId) => `/customer/unit-orders/${orderId}/resubmit-down-payment`,
    selectUnitOrderFulfillment: (orderId) => `/customer/unit-orders/${orderId}/fulfillment`,
    itemOrders: "/customer/item-orders",
    storeItemOrder: "/customer/item-orders",
    completeItemOrderPayment: (orderId) => `/customer/item-orders/${orderId}/complete-payment`,
    selectItemOrderFulfillment: (orderId) => `/customer/item-orders/${orderId}/fulfillment`,
    cancelItemOrder: (orderId) => `/customer/item-orders/${orderId}/cancel`,
    feedback: "/customer/feedback",
    complaints: "/customer/complaints",
    storeComplaint: "/customer/complaints",
    supportChat: "/customer/support-chat",
    sendSupportChat: "/customer/support-chat",
    markSupportChatRead: "/customer/support-chat/mark-read",
    announcements: "/customer/announcements",
    warrantyContext: "/customer/warranty-tracking/context",
    trackWarranty: "/customer/warranty-tracking/track",
    completeForecastCycle: (forecastId) => `/customer/forecasts/${forecastId}/complete-cycle`,
    acknowledgeForecastAlert: (forecastId) => `/customer/forecasts/${forecastId}/acknowledge`,
    receiptPrint: (receiptId) => `/customer/receipts/${receiptId}/print`,
    receiptPdf: (receiptId) => `/customer/receipts/${receiptId}/pdf`,
    resubmitBusinessVerification: "/customer/business-verification/resubmit",
};

export const STAFF_ROLE_OPTIONS = [
    { role_id: 2, role: "Manager" },
    { role_id: 3, role: "Admin Assistant" },
    { role_id: 4, role: "Tools Man" },
    { role_id: 5, role: "Technician" },
    { role_id: 7, role: "Head Technician" },
];

export const ANNOUNCEMENT_ROLE_OPTIONS = [
    { role_id: null, role: "All Staff" },
    { role_id: 1, role: "Super Admin" },
    { role_id: 2, role: "Manager" },
    { role_id: 3, role: "Admin Assistant" },
    { role_id: 4, role: "Tools Man" },
    { role_id: 5, role: "Technician" },
    { role_id: 7, role: "Head Technician" },
    { role_id: 6, role: "Customer" },
];

export const INVENTORY_TYPE_OPTIONS = ["Tool", "Material", "Spare Part"];

// Inventory mode options
export const INVENTORY_MODE_OPTIONS = ["worker", "sale"];

// Tool subtype options
export const TOOL_SUBTYPE_OPTIONS = ["power", "hand"];

// Inventory status options
export const INVENTORY_STATUS_OPTIONS = ["Available", "Borrowed", "Lost/Damaged"];

// Unit options for comboboxes
export const UNIT_OPTIONS = ['can', 'roll', 'm', 'pc', 'set', 'unit', 'L', 'kg', 'box', 'pair', 'spool'];

// Brand options for comboboxes
export const BRAND_OPTIONS = ['Daikin', 'Carrier', 'Mitsubishi', 'Panasonic', 'LG', 'Midea', 'Samsung', 'Haier', 'Toshiba'];

// Part names for comboboxes
export const PART_NAMES = ['Capacitor 35+5 MFD', 'Contactor 25A', 'Fan Motor 1/5HP', 'Thermistor Sensor', 'PCB Control Board', 'Expansion Valve', 'Drain Pan', 'Filter Drier', 'Relay Switch', 'Overload Protector'];

// Worker material names for comboboxes
export const WORKER_MATERIAL_NAMES = [
    'Refrigerant R32 (1kg)', 'Refrigerant R410A (1kg)', 'Copper Pipe 1/4"', 'Copper Pipe 3/8"',
    'Insulation Tape', 'Electrical Cable 2.0mm', 'AC Coil Cleaner (spray)',
    'Flux Paste', 'Brazing Rod', 'PVC Drain Hose', 'Filter Mesh', 'Condenser Fins',
];

// Sale item names for comboboxes
export const SALE_ITEM_NAMES = [
    'AC Coil Cleaner (spray)', 'Insulation Tape', 'Refrigerant R32 (1kg)', 'Refrigerant R410A (1kg)',
    'Pipe Flaring Tool', 'Digital Clamp Meter', 'Manifold Gauge Set', 'Vacuum Pump',
    'Torque Wrench Set', 'Drill Machine',
];

// Power tool names for comboboxes
export const POWER_TOOL_NAMES = [
    'Manifold Gauge Set', 'Vacuum Pump', 'Digital Clamp Meter', 'Cordless Drill',
    'Refrigerant Recovery Machine', 'High-Pressure Washer', 'Cable Tester', 'Level Meter',
];

// Hand tool names for comboboxes
export const HAND_TOOL_NAMES = [
    'Pipe Flaring Tool Set', 'Torque Wrench Set', 'Screwdriver Set', 'Hex Key Set',
    'Pliers Set', 'Wire Stripper Set', 'Tape Measure', 'Utility Knife Set',
];

export const AC_TYPE_OPTIONS = [
    "Window",
    "Split",
    "Cassette",
    "Floor Mounted",
    "Ceiling Suspended",
    "Ducted / Concealed",
    "Central / Package Unit",
    "VRF / VRV System",
    "Multi-Split",
    "Portable AC",
    "Other",
];

export const AC_MOTOR_TYPE_OPTIONS = [
    "Inverter",
    "Non-Inverter",
];

export const BOOKING_MOTOR_TYPE_OPTIONS = [
    "Inverter",
    "Non-Inverter",
    "Not Sure",
];

export const AC_STATUS_OPTIONS = [
    "Available",
    "Reserved",
    "Sold",
    "Order Base",
    "Defect",
    "Archived",
];

export const SPARE_PART_STATUS_OPTIONS = [
    "Available / On Hand",
    "Order Base",
    "Defect",
    "Warranty Reserved",
    "Sold",
];

export const ROLE_COLORS = {
    "All Staff": "#2563EB",
    "Super Admin": "#10213F",
    Manager: "#1D4ED8",
    "Admin Assistant": "#2563EB",
    "Tools Man": "#3B82F6",
    Technician: "#2563EB",
    "Head Technician": "#10213F",
    Customer: "#64748B",
};

export const ACTION_COLORS = {
    CREATE: "#16A34A",
    APPROVE: "#2563EB",
    UPDATE: "#2563EB",
    ARCHIVE: "#64748B",
    RESTORE: "#16A34A",
    REPORT: "#D97706",
    CHECKOUT: "#D97706",
    DAMAGE_REPORT: "#DC2626",
    ANNOUNCE: "#2563EB",
    CANCEL: "#DC2626",
    COMPLETE: "#16A34A",
    INVENTORY: "#2563EB",
    PROMOTE: "#10213F",
};

export function asNumber(value, fallback = 0) {
    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : fallback;
}

export function parseDate(value) {
    if (!value) {
        return null;
    }

    if (value instanceof Date) {
        return Number.isNaN(value.getTime()) ? null : value;
    }

    const stringValue = String(value).trim();

    if (!stringValue) {
        return null;
    }

    if (/^\d{4}-\d{2}-\d{2}$/.test(stringValue)) {
        const [year, month, day] = stringValue.split("-").map(Number);
        return new Date(year, month - 1, day);
    }

    // Parse wall-clock datetime "YYYY-MM-DD HH:MM:SS" or "YYYY-MM-DDTHH:MM:SS" directly in local time
    // to prevent UTC ("Z") offset shifts between Pending and Approved bookings.
    const wallClockMatch = stringValue.match(
        /^(\d{4})-(\d{2})-(\d{2})[T\s](\d{2}):(\d{2})(?::(\d{2}))?/,
    );
    if (wallClockMatch) {
        const [, y, m, d, hh, mm, ss] = wallClockMatch;
        return new Date(
            Number(y),
            Number(m) - 1,
            Number(d),
            Number(hh),
            Number(mm),
            Number(ss || 0),
        );
    }

    const normalized = stringValue.includes("T")
        ? stringValue
        : stringValue.replace(" ", "T");
    const parsed = new Date(normalized);

    return Number.isNaN(parsed.getTime()) ? null : parsed;
}

function formatTimestamp(value, options) {
    const parsed = parseDate(value);

    if (!parsed) {
        return value ? String(value) : "—";
    }

    return new Intl.DateTimeFormat("en-PH", options).format(parsed);
}

export function formatCurrency(value) {
    return new Intl.NumberFormat("en-PH", {
        style: "currency",
        currency: "PHP",
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    }).format(asNumber(value));
}

export function formatDate(value, options = {}) {
    return formatTimestamp(value, {
        month: "short",
        day: "numeric",
        year: "numeric",
        ...options,
    });
}

export function formatDateTime(value, options = {}) {
    return formatTimestamp(value, {
        month: "short",
        day: "numeric",
        year: "numeric",
        hour: "numeric",
        minute: "2-digit",
        ...options,
    });
}

export function toInputDate(value) {
    const parsed = parseDate(value);

    if (!parsed) {
        return "";
    }

    const adjusted = new Date(
        parsed.getTime() - parsed.getTimezoneOffset() * 60 * 1000,
    );

    return adjusted.toISOString().slice(0, 10);
}

export function getInitials(value) {
    const parts = String(value || "")
        .split(/\s+/)
        .filter(Boolean);

    if (parts.length === 0) {
        return "NA";
    }

    return parts
        .slice(0, 2)
        .map((part) => part[0].toUpperCase())
        .join("");
}

export function extractErrorMessage(
    error,
    fallback = "Something went wrong.",
) {
    const validationErrors = error?.response?.data?.errors;

    if (validationErrors && typeof validationErrors === "object") {
        const firstKey = Object.keys(validationErrors)[0];
        const firstMessage = validationErrors[firstKey]?.[0];

        if (firstMessage) {
            return firstMessage;
        }
    }

    return (
        error?.response?.data?.message ||
        error?.message ||
        fallback
    );
}

/**
 * Normalize inventory item from API response
 * Handles both legacy and enhanced inventory formats
 */
export function normalizeInventoryItem(item) {
    if (!item) return null;

    const quantityOnHand = asNumber(item?.quantity_on_hand);
    const reorderLevel = asNumber(item?.reorder_level);
    const initialStock = item?.initial_stock !== null && item?.initial_stock !== undefined 
        ? asNumber(item?.initial_stock) 
        : quantityOnHand;
    const capital = asNumber(item?.capital);
    const profit = asNumber(item?.profit);
    const sellingPrice = item?.selling_price !== null && item?.selling_price !== undefined && item?.selling_price !== ""
        ? asNumber(item?.selling_price)
        : (capital + profit);

    let brands = [];
    if (Array.isArray(item?.compatible_brands)) {
        brands = item.compatible_brands;
    } else if (typeof item?.compatible_brands === 'string') {
        try {
            const parsed = JSON.parse(item.compatible_brands);
            brands = Array.isArray(parsed) ? parsed : item.compatible_brands.split(',').map(b => b.trim()).filter(Boolean);
        } catch {
            brands = item.compatible_brands.split(',').map(b => b.trim()).filter(Boolean);
        }
    }

    return {
        item_id: item.item_id,
        item_name: item.item_name || '',
        item_type: item.item_type || 'Material',
        inventory_mode: item.inventory_mode || 'worker',
        tool_subtype: item.tool_subtype || null,
        folder_id: item.folder_id ? Number(item.folder_id) : null,
        sub_category: item.sub_category || item.category || '',
        category: item.sub_category || item.category || '',
        compatible_brands: brands,
        serial_number: item.serial_number || null,
        quantity_on_hand: quantityOnHand,
        initial_stock: initialStock,
        reorder_level: reorderLevel,
        unit: item.unit || '',
        capital: capital,
        profit: profit,
        selling_price: sellingPrice,
        supplier_name: item.supplier_name || null,
        managed_by: item.managed_by || '',
        is_archived: Boolean(item.is_archived),
        archived_at: item.archived_at || null,
        status: item.status || 'Available',
        added_at: item.created_at || item.added_at || item.last_updated,
        last_updated: item.last_updated,
        low_stock: typeof item?.low_stock === 'boolean' 
            ? item.low_stock 
            : quantityOnHand <= reorderLevel,
    };
}

export function normalizeSparePart(part) {
    if (!part) return null;

    const quantityOnHand = asNumber(part?.quantity_on_hand ?? part?.qty);
    const reorderLevel = asNumber(part?.reorder_level);
    const initialStock = part?.initial_stock !== null && part?.initial_stock !== undefined 
        ? asNumber(part?.initial_stock) 
        : quantityOnHand;
    const capital = asNumber(part?.capital);
    const sellingPrice = part?.selling_price !== null && part?.selling_price !== undefined && part?.selling_price !== ""
        ? asNumber(part?.selling_price)
        : (capital + asNumber(part?.profit));
    const profit = asNumber(part?.profit, Math.max(0, sellingPrice - capital));

    let brands = [];
    if (Array.isArray(part?.compatible_brands)) {
        brands = part.compatible_brands;
    } else if (typeof part?.compatible_brands === 'string') {
        try {
            const parsed = JSON.parse(part.compatible_brands);
            brands = Array.isArray(parsed) ? parsed : part.compatible_brands.split(',').map(b => b.trim()).filter(Boolean);
        } catch {
            brands = part.compatible_brands.split(',').map(b => b.trim()).filter(Boolean);
        }
    }

    const explicitStatus = part?.status;
    const status = explicitStatus 
        ? explicitStatus 
        : (quantityOnHand === 0 ? 'Out of Stock' : (quantityOnHand <= reorderLevel ? 'Low Stock' : 'Available / On Hand'));

    return {
        part_id: part.item_id || part.part_id,
        item_id: part.item_id || part.part_id,
        part_name: part.part_name || part.item_name || '',
        item_name: part.item_name || part.part_name || '',
        item_type: 'Spare Part',
        folder_id: part.folder_id ? Number(part.folder_id) : null,
        sub_category: part.sub_category || part.category || '',
        category: part.sub_category || part.category || '',
        compatible_brands: brands,
        quantity_on_hand: quantityOnHand,
        initial_stock: initialStock,
        reorder_level: reorderLevel,
        unit: part.unit || '',
        capital: capital,
        selling_price: sellingPrice,
        profit: profit,
        supplier: part.supplier || part.supplier_name || '',
        supplier_name: part.supplier_name || part.supplier || '',
        status: status,
        reservation_source: part.reservation_source || null,
        is_warranty_reserved: Boolean(part.is_warranty_reserved || status === 'Warranty Reserved'),
        reserved_for_ac_unit_id: part.reserved_for_ac_unit_id || null,
        reserved_for_serial: part.reserved_for_serial || null,
        reserved_for_unit_label: part.reserved_for_unit_label || null,
        source_item_id: part.source_item_id || null,
        warranty_start_date: part.warranty_start_date || null,
        warranty_expiry_date: part.warranty_expiry_date || null,
        warranty_days_left: part.warranty_days_left !== undefined && part.warranty_days_left !== null ? Number(part.warranty_days_left) : null,
        added_at: part.created_at || part.added_at || part.last_updated || '',
        last_updated: part.last_updated || part.updated_at || '',
        low_stock: quantityOnHand <= reorderLevel,
    };
}

export function normalizeAcUnit(unit) {
    if (!unit) return null;
    
    const purchasePrice = asNumber(unit?.purchase_price);
    const sellingPrice = unit?.selling_price === null || unit?.selling_price === undefined || unit?.selling_price === ""
        ? null
        : asNumber(unit?.selling_price);
    const soldPrice = unit?.sold_price !== null && unit?.sold_price !== undefined
        ? asNumber(unit?.sold_price)
        : (sellingPrice ?? purchasePrice);
    const profit = unit?.profit !== null && unit?.profit !== undefined
        ? asNumber(unit?.profit)
        : Math.max(0, soldPrice - purchasePrice);

    return {
        ac_unit_id: unit.ac_unit_id,
        brand: unit.brand || '',
        model: unit.model || '',
        serial_number: unit.serial_number || '',
        horsepower: asNumber(unit?.horsepower),
        ac_type: unit.ac_type || 'Split',
        motor_type: unit.motor_type === 'Non-Inverter' ? 'Non-Inverter' : 'Inverter',
        refrigerant_type: unit.refrigerant_type || null,
        supplier: unit.supplier || null,
        purchase_price: purchasePrice,
        selling_price: sellingPrice,
        purchase_date: unit.purchase_date,
        warranty_period: asNumber(unit?.warranty_period),
        warranty_tiers: Array.isArray(unit?.warranty_tiers) ? unit.warranty_tiers : [],
        warranty_tiers_evaluated: Array.isArray(unit?.warranty_tiers_evaluated) ? unit.warranty_tiers_evaluated : [],
        has_warranty: typeof unit?.has_warranty === 'boolean'
            ? unit.has_warranty
            : (Array.isArray(unit?.warranty_tiers) ? unit.warranty_tiers.length > 0 : asNumber(unit?.warranty_period) > 0),
        warranty_overall_status: unit.warranty_overall_status || (unit.warranty_status || 'None'),
        warranty_start_date: unit.warranty_start_date || null,
        warranty_expiry_date: unit.warranty_expiry_date || null,
        warranty_days_left: unit.warranty_days_left !== undefined && unit.warranty_days_left !== null ? Number(unit.warranty_days_left) : null,
        warranty_status: unit.warranty_status || 'Not Activated',
        reserved_spare_parts: Array.isArray(unit.reserved_spare_parts) ? unit.reserved_spare_parts : [],
        status: unit.status || 'Available',
        expected_arrival: unit.expected_arrival || null,
        image_path: unit.image_path || null,
        image_url: unit.image_url || null,
        sale_id: unit.sale_id || null,
        booking_id: unit.booking_id || null,
        customer_name: unit.customer_name || null,
        customer_contact: unit.customer_contact || null,
        customer_address: unit.customer_address || null,
        payment_method: unit.payment_method || null,
        sold_price: soldPrice,
        profit: profit,
        sold_by_name: unit.sold_by_name || null,
        sold_at: unit.sold_at || null,
        created_at: unit.created_at,
        updated_at: unit.updated_at,
    };
}

export function buildAnnualRevenue(monthlyRevenue = []) {
    const grouped = monthlyRevenue.reduce((carry, row) => {
        const year = String(row?.year_month || "").slice(0, 4) || "Unknown";

        if (!carry[year]) {
            carry[year] = {
                year,
                revenue: 0,
                profit: 0,
                service_revenue: 0,
                tools_materials_revenue: 0,
                ac_units_revenue: 0,
                bookings: 0,
            };
        }

        carry[year].revenue += asNumber(row?.revenue);
        carry[year].profit += asNumber(row?.profit);
        carry[year].service_revenue += asNumber(row?.service_revenue);
        carry[year].tools_materials_revenue += asNumber(row?.tools_materials_revenue);
        carry[year].ac_units_revenue += asNumber(row?.ac_units_revenue);
        carry[year].bookings += asNumber(row?.bookings);

        return carry;
    }, {});

    return Object.values(grouped).sort((left, right) =>
        String(left.year).localeCompare(String(right.year)),
    );
}

export const BUSINESS_MAX_DAILY_ATTEMPTS = 5;

export const BUSINESS_REGISTRATION_FIELDS = [
    { key: "company_name", label: "Company Name", group: "Company" },
    { key: "tin", label: "TIN", group: "Company" },
    { key: "business_permit", label: "Business Proof", group: "Company" },
    { key: "given_name", label: "First Name", group: "Representative" },
    { key: "last_name", label: "Last Name", group: "Representative" },
    { key: "representative_role", label: "Job Title / Role", group: "Representative" },
    { key: "contact_number", label: "Contact Number", group: "Representative" },
    { key: "email", label: "Corporate Email", group: "Representative" },
    { key: "street_house", label: "Street / Building", group: "Address" },
    { key: "barangay", label: "Barangay", group: "Address" },
    { key: "city", label: "City", group: "Address" },
    { key: "province", label: "Province", group: "Address" },
    { key: "landmark", label: "Landmark", group: "Address" },
];

export function getBusinessFieldLabel(key) {
    return BUSINESS_REGISTRATION_FIELDS.find((f) => f.key === key)?.label || key;
}

export function parseStructuredBusinessAddress(address) {
    let raw = String(address || "").trim();
    const res = {
        street_house: "",
        barangay: "",
        city: "",
        province: "",
        landmark: "",
    };
    if (!raw) return res;

    const lm = raw.match(/\(Landmark:\s*([^)]*)\)\s*$/i);
    if (lm) {
        res.landmark = String(lm[1] || "").trim();
        raw = raw.replace(/\(Landmark:\s*[^)]*\)\s*$/i, "").trim();
    }

    const parts = raw.split(",").map((p) => p.trim()).filter(Boolean);
    const brgyIdx = parts.findIndex((p) => /^(brgy\.?|barangay)\s+/i.test(p));
    if (brgyIdx !== -1) {
        res.street_house = parts.slice(0, brgyIdx).join(", ");
        res.barangay = parts[brgyIdx].replace(/^(brgy\.?|barangay)\s+/i, "").trim();
        res.city = parts[brgyIdx + 1] || "";
        res.province = parts.slice(brgyIdx + 2).join(", ");
        return res;
    }

    if (parts.length >= 4) {
        res.province = parts[parts.length - 1];
        res.city = parts[parts.length - 2];
        res.barangay = parts[parts.length - 3];
        res.street_house = parts.slice(0, parts.length - 3).join(", ");
    } else if (parts.length === 3) {
        [res.street_house, res.city, res.province] = parts;
    } else if (parts.length === 2) {
        [res.street_house, res.city] = parts;
    } else {
        res.street_house = raw;
    }
    return res;
}

export function formatStorageUrl(url) {
    if (!url || typeof url !== "string") return "";
    if (url.startsWith("blob:") || url.startsWith("data:")) return url;
    const normalized = url.replace(
        /^https?:\/\/(?:localhost|127\.0\.0\.1)(?::\d+)?\/storage\//i,
        "/storage/"
    );
    if (normalized.startsWith("http://") || normalized.startsWith("https://")) {
        return normalized;
    }
    return normalized.startsWith("/")
        ? normalized
        : `/storage/${normalized.replace(/^storage\//, "")}`;
}

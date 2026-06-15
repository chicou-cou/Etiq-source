"use strict";

/* ============================================================================
 *  CONFIG PDF.js
 * ========================================================================== */
if (window.pdfjsLib) pdfjsLib.GlobalWorkerOptions.workerSrc = "lib/pdf.worker.min.js";

/* db* = wrappers API serveur (nom historique). */

/* ============================================================================
 *  ÉTAT
 * ========================================================================== */
const state = {
  currentProject: null,
  managedProject: null,
  projectToken: 0,
  csvImports: [],
  selectedCsvId: null,
  templates: [],
  headers: [],
  rows: [],
  fileName: "",
  query: "",
  customFonts: [],   // [{ id, name, family, blob }]
  groups: [],        // [{ id, name, sep, cols: [colName] }]
  currentUser: null,
  sharingEnabled: false,
  pendingInvitations: 0,
  projectMemberCount: 0,
  templateChatEnabled: false,
  templateChatTableReady: true,
  chat: {
    open: false,
    pollTimer: null,
  },
  cachedProjects: [],
  expandedProjectId: null,
  expandedProjectTemplates: [],
  expandedProjectLoading: false,
  expandedProjectError: "",
  templateUploadProjectId: null,
  projectSelectMode: false,
  selectedProjectIds: new Set(),
  cal: {
    templateId: null,
    zones: [],            // [{ col, x, y, w, h, type }]  (x,y,w,h en fractions 0..1)
    selectedColumn: null,
    pageW: 0,
    pageH: 0,
    labelWPt: 0,
    labelHPt: 0,
  },
  sheet: {
    format: "A4",
    orientation: "portrait",
    marginMm: 5,
    gapMm: 2,
  },
};

// Brouillon en cours d'édition dans la modale de groupe
let groupDraft = null;

/* ============================================================================
 *  RÉFÉRENCES DOM
 * ========================================================================== */
const els = {
  projectScreen: document.getElementById("projectScreen"),
  projectCreateForm: document.getElementById("projectCreateForm"),
  projectNameInput: document.getElementById("projectNameInput"),
  projectStatus: document.getElementById("projectStatus"),
  projectList: document.getElementById("projectList"),
  projectTemplateUploadInput: document.getElementById("projectTemplateUploadInput"),
  projectsListToolbar: document.getElementById("projectsListToolbar"),
  projectsToggleSelectBtn: document.getElementById("projectsToggleSelectBtn"),
  projectsBulkBar: document.getElementById("projectsBulkBar"),
  projectsSelectAll: document.getElementById("projectsSelectAll"),
  projectsBulkCount: document.getElementById("projectsBulkCount"),
  projectsBulkDeleteBtn: document.getElementById("projectsBulkDeleteBtn"),
  projectsBulkCancelBtn: document.getElementById("projectsBulkCancelBtn"),
  projectManageModal: document.getElementById("projectManageModal"),
  projectManageTitle: document.getElementById("projectManageTitle"),
  projectManageStatus: document.getElementById("projectManageStatus"),
  manageCsvList: document.getElementById("manageCsvList"),
  manageTemplateList: document.getElementById("manageTemplateList"),
  manageAddCsvBtn: document.getElementById("manageAddCsvBtn"),
  manageCsvInput: document.getElementById("manageCsvInput"),
  manageAddTemplateBtn: document.getElementById("manageAddTemplateBtn"),
  manageTemplateInput: document.getElementById("manageTemplateInput"),
  manageProjectNameInput: document.getElementById("manageProjectNameInput"),
  manageRenameProjectBtn: document.getElementById("manageRenameProjectBtn"),
  manageDeleteProjectBtn: document.getElementById("manageDeleteProjectBtn"),
  manageDuplicateProjectBtn: document.getElementById("manageDuplicateProjectBtn"),
  inviteMemberRole: document.getElementById("inviteMemberRole"),
  appHeader: document.getElementById("appHeader"),
  appMain: document.getElementById("appMain"),
  currentProjectName: document.getElementById("currentProjectName"),
  backProjectsBtn: document.getElementById("backProjectsBtn"),

  csvCard: document.getElementById("csvCard"),
  csvSelect: document.getElementById("csvSelect"),
  csvBtn: document.getElementById("csvBtn"),
  csvInput: document.getElementById("csvInput"),
  csvStrip: document.getElementById("csvStrip"),
  noCsvs: document.getElementById("noCsvs"),
  csvStatus: document.getElementById("csvStatus"),

  importFontBtn: document.getElementById("importFontBtn"),
  fontInput: document.getElementById("fontInput"),
  customFontsList: document.getElementById("customFontsList"),

  calStatus: document.getElementById("calStatus"),
  calClearBtn: document.getElementById("calClearBtn"),
  calSaveBtn: document.getElementById("calSaveBtn"),
  calPreviewBtn: document.getElementById("calPreviewBtn"),
  calExportBtn: document.getElementById("calExportBtn"),
  labelPreviewModal: document.getElementById("labelPreviewModal"),
  labelPreviewFrame: document.getElementById("labelPreviewFrame"),
  labelPreviewSubtitle: document.getElementById("labelPreviewSubtitle"),
  labelPreviewStatus: document.getElementById("labelPreviewStatus"),
  labelPreviewExportBtn: document.getElementById("labelPreviewExportBtn"),
  duplicateProjectModal: document.getElementById("duplicateProjectModal"),
  duplicateProjectForm: document.getElementById("duplicateProjectForm"),
  duplicateProjectName: document.getElementById("duplicateProjectName"),
  duplicateCopyMembers: document.getElementById("duplicateCopyMembers"),
  duplicateCopyChat: document.getElementById("duplicateCopyChat"),
  csvPreviewModal: document.getElementById("csvPreviewModal"),
  csvPreviewMeta: document.getElementById("csvPreviewMeta"),
  csvPreviewTableWrap: document.getElementById("csvPreviewTableWrap"),
  csvPreviewConfirmBtn: document.getElementById("csvPreviewConfirmBtn"),
  calPlaceholder: document.getElementById("calPlaceholder"),
  calEditor: document.getElementById("calEditor"),
  calColumnList: document.getElementById("calColumnList"),
  createGroupBtn: document.getElementById("createGroupBtn"),
  groupModal: document.getElementById("groupModal"),
  groupModalTitle: document.getElementById("groupModalTitle"),
  grpName: document.getElementById("grpName"),
  grpSep: document.getElementById("grpSep"),
  grpPresets: document.getElementById("grpPresets"),
  grpCols: document.getElementById("grpCols"),
  grpPreview: document.getElementById("grpPreview"),
  grpSaveBtn: document.getElementById("grpSaveBtn"),
  grpDeleteBtn: document.getElementById("grpDeleteBtn"),
  calStage: document.getElementById("calStage"),
  calCanvas: document.getElementById("calCanvas"),
  calOverlay: document.getElementById("calOverlay"),
  calLoading: document.getElementById("calLoading"),

  sheetFormat: document.getElementById("sheetFormat"),
  sheetOrientation: document.getElementById("sheetOrientation"),
  sheetMargin: document.getElementById("sheetMargin"),
  sheetGap: document.getElementById("sheetGap"),
  sheetPreviewPage: document.getElementById("sheetPreviewPage"),
  sheetPreviewGrid: document.getElementById("sheetPreviewGrid"),
  sheetPreviewHint: document.getElementById("sheetPreviewHint"),
  sheetStats: document.getElementById("sheetStats"),
  sheetExportBtn: document.getElementById("sheetExportBtn"),

  dataDetails: document.getElementById("dataDetails"),
  fileName: document.getElementById("fileName"),
  rowCount: document.getElementById("rowCount"),
  searchInput: document.getElementById("searchInput"),
  exportBtn: document.getElementById("exportBtn"),
  table: document.getElementById("dataTable"),

  errorBox: document.getElementById("errorBox"),
  genOverlay: document.getElementById("genOverlay"),
  genText: document.getElementById("genText"),
  themeToggle: document.getElementById("themeToggle"),
  loginScreen: document.getElementById("loginScreen"),
  loginForm: document.getElementById("loginForm"),
  loginTitle: document.getElementById("loginTitle"),
  loginSubtitle: document.getElementById("loginSubtitle"),
  loginUsername: document.getElementById("loginUsername"),
  loginPassword: document.getElementById("loginPassword"),
  loginSubmitBtn: document.getElementById("loginSubmitBtn"),
  loginToggleMode: document.getElementById("loginToggleMode"),
  loginError: document.getElementById("loginError"),
  loggedInAs: document.getElementById("loggedInAs"),
  adminPanelBtn: document.getElementById("adminPanelBtn"),
  adminPanelBtnApp: document.getElementById("adminPanelBtnApp"),

  accountRailBtn: document.getElementById("accountRailBtn"),
  accountPanel: document.getElementById("accountPanel"),
  accountPanelClose: document.getElementById("accountPanelClose"),
  accountPanelUsername: document.getElementById("accountPanelUsername"),
  accountDisplayName: document.getElementById("accountDisplayName"),
  accountSaveNameBtn: document.getElementById("accountSaveNameBtn"),
  accountCurrentPassword: document.getElementById("accountCurrentPassword"),
  accountNewPassword: document.getElementById("accountNewPassword"),
  accountConfirmPassword: document.getElementById("accountConfirmPassword"),
  accountChangePasswordBtn: document.getElementById("accountChangePasswordBtn"),
  accountInvitationsBtn: document.getElementById("accountInvitationsBtn"),
  accountInvitationsBadge: document.getElementById("accountInvitationsBadge"),
  accountLogoutBtn: document.getElementById("accountLogoutBtn"),
  accountPanelStatus: document.getElementById("accountPanelStatus"),

  invitationsModal: document.getElementById("invitationsModal"),
  invitationsList: document.getElementById("invitationsList"),
  invitationsEmpty: document.getElementById("invitationsEmpty"),

  inviteMemberBtn: document.getElementById("inviteMemberBtn"),
  inviteMemberModal: document.getElementById("inviteMemberModal"),
  inviteMemberSubtitle: document.getElementById("inviteMemberSubtitle"),
  inviteUserSearch: document.getElementById("inviteUserSearch"),
  inviteSearchHint: document.getElementById("inviteSearchHint"),
  inviteUserResults: document.getElementById("inviteUserResults"),
  inviteMemberStatus: document.getElementById("inviteMemberStatus"),
  manageMembersSection: document.getElementById("manageMembersSection"),
  manageOwnerSection: document.getElementById("manageOwnerSection"),
  manageInviteBtn: document.getElementById("manageInviteBtn"),
  manageMembersList: document.getElementById("manageMembersList"),

  projectMembersSection: document.getElementById("projectMembersSection"),
  projectMembersHint: document.getElementById("projectMembersHint"),
  projectMembersInviteBtn: document.getElementById("projectMembersInviteBtn"),
  projectMembersList: document.getElementById("projectMembersList"),
  projectPendingBlock: document.getElementById("projectPendingBlock"),
  projectPendingList: document.getElementById("projectPendingList"),
  projectMembersStatus: document.getElementById("projectMembersStatus"),

  appWorkspace: document.getElementById("appWorkspace"),
  chatRailBtn: document.getElementById("chatRailBtn"),
  chatPanel: document.getElementById("chatPanel"),
  chatPanelClose: document.getElementById("chatPanelClose"),
  chatPanelTitle: document.getElementById("chatPanelTitle"),
  chatTemplateHint: document.getElementById("chatTemplateHint"),
  chatSetupNotice: document.getElementById("chatSetupNotice"),
  chatSetupNoticeText: document.getElementById("chatSetupNoticeText"),
  chatMessages: document.getElementById("chatMessages"),
  chatSendForm: document.getElementById("chatSendForm"),
  chatMessageInput: document.getElementById("chatMessageInput"),
  chatPanelContent: document.getElementById("chatPanelContent"),
};

let loginMode = "login";
let registrationEnabled = false;

/* ============================================================================
 *  API SERVEUR (PHP + MySQL)
 * ========================================================================== */
const API_URL = "api.php";

function currentProjectId() {
  return state.currentProject ? state.currentProject.id : null;
}

function requireProject() {
  const id = currentProjectId();
  if (!id) throw new Error("Aucun projet sélectionné.");
  return id;
}

function isActiveProject(token) {
  return state.currentProject && state.projectToken === token;
}

function formatUserDisplayLabel(user) {
  if (!user) return "";
  if (user.display_name) return `${user.display_name} (@${user.username})`;
  return user.username;
}

function applyCurrentUserToUi(user) {
  const label = formatUserDisplayLabel(user);
  if (els.loggedInAs) els.loggedInAs.textContent = label;
  if (els.accountPanelUsername) els.accountPanelUsername.textContent = user?.username || "";
  if (els.accountDisplayName) {
    els.accountDisplayName.value = user?.display_name || "";
  }
}

function setAccountPanelStatus(message, type = "") {
  if (!els.accountPanelStatus) return;
  if (!message) {
    els.accountPanelStatus.hidden = true;
    els.accountPanelStatus.textContent = "";
    els.accountPanelStatus.classList.remove("is-error", "is-success");
    return;
  }
  els.accountPanelStatus.hidden = false;
  els.accountPanelStatus.textContent = message;
  els.accountPanelStatus.classList.remove("is-error", "is-success");
  if (type === "error") els.accountPanelStatus.classList.add("is-error");
  if (type === "success") els.accountPanelStatus.classList.add("is-success");
}

function openAccountPanel() {
  if (!state.currentUser || !els.accountPanel) return;
  closeChatPanel();
  applyCurrentUserToUi(state.currentUser);
  setAccountPanelStatus("");
  els.accountPanel.hidden = false;
  document.body.classList.add("account-panel-open");
  if (els.accountRailBtn) els.accountRailBtn.setAttribute("aria-expanded", "true");
}

function closeAccountPanel() {
  document.body.classList.remove("account-panel-open");
  if (els.accountPanel) els.accountPanel.hidden = true;
  if (els.accountRailBtn) els.accountRailBtn.setAttribute("aria-expanded", "false");
  setAccountPanelStatus("");
}

function toggleAccountPanel() {
  if (document.body.classList.contains("account-panel-open")) closeAccountPanel();
  else openAccountPanel();
}

function showLoginScreen(message = "") {
  state.currentUser = null;
  state.sharingEnabled = false;
  state.pendingInvitations = 0;
  state.projectMemberCount = 0;
  state.templateChatEnabled = false;
  stopChatPolling();
  closeChatPanel();
  closeAccountPanel();
  if (els.appWorkspace) els.appWorkspace.hidden = true;
  els.loginScreen.hidden = false;
  els.projectScreen.hidden = true;
  els.appHeader.hidden = true;
  els.appMain.hidden = true;
  els.loginError.hidden = !message;
  els.loginError.textContent = message;
  updateAdminLinkVisibility(null);
  updateSharingUi();
  updateChatUi();
}

function updateAdminLinkVisibility(user) {
  const show = !!(user && user.is_admin);
  if (els.adminPanelBtn) els.adminPanelBtn.hidden = !show;
  if (els.adminPanelBtnApp) els.adminPanelBtnApp.hidden = !show;
}

function showMainApp(user) {
  state.currentUser = user || null;
  els.loginScreen.hidden = true;
  if (els.appWorkspace) els.appWorkspace.hidden = false;
  els.projectScreen.hidden = false;
  applyCurrentUserToUi(user);
  updateAdminLinkVisibility(user);
  updateSharingUi();
  updateChatUi();
}

function setLoginMode(mode) {
  loginMode = mode === "register" ? "register" : "login";
  const isRegister = loginMode === "register";
  els.loginTitle.textContent = isRegister ? "Créer un compte" : "Connexion";
  els.loginSubtitle.textContent = isRegister
    ? "Choisissez un pseudo et un mot de passe (10 caractères minimum, lettre + chiffre)."
    : "Accédez à vos projets d'étiquettes.";
  els.loginSubmitBtn.textContent = isRegister ? "Créer le compte" : "Se connecter";
  els.loginToggleMode.textContent = isRegister ? "Se connecter" : "Créer un compte";
  const switchText = document.querySelector(".login-switch-text");
  if (switchText) {
    switchText.textContent = isRegister ? "Déjà un compte ?" : "Pas encore de compte ?";
  }
  els.loginPassword.autocomplete = isRegister ? "new-password" : "current-password";
}

function updateRegistrationUi(enabled) {
  registrationEnabled = !!enabled;
  const divider = document.querySelector(".login-divider");
  const switchBlock = document.querySelector(".login-switch");
  if (divider) divider.hidden = !registrationEnabled;
  if (switchBlock) switchBlock.hidden = !registrationEnabled;
  if (!registrationEnabled && loginMode === "register") {
    setLoginMode("login");
  }
}

async function apiRequest(action, options = {}) {
  const method = options.method || "GET";
  const params = new URLSearchParams({ action });
  if (options.projectId) params.set("project_id", options.projectId);
  if (options.query) {
    for (const [key, value] of Object.entries(options.query)) params.set(key, value);
  }

  const controller = new AbortController();
  const timeoutId = setTimeout(() => controller.abort(), options.timeout || 12000);
  const fetchOptions = { method, signal: controller.signal, cache: "no-store", credentials: "include" };
  if (options.formData) {
    fetchOptions.body = options.formData;
  } else if (options.body !== undefined) {
    fetchOptions.headers = { "Content-Type": "application/json" };
    fetchOptions.body = JSON.stringify(options.body);
  }
  applyCsrfToFetchOptions(fetchOptions, method);

  try {
    const response = await fetch(`${API_URL}?${params.toString()}`, fetchOptions);
    const text = await response.text();
    let payload = {};
    try {
      payload = text ? JSON.parse(text) : {};
    } catch (e) {
      if (/Fatal error|Warning:|Parse error/i.test(text)) {
        const snippet = text.replace(/<[^>]+>/g, " ").trim().slice(0, 200);
        throw new Error("Erreur PHP sur le serveur : " + snippet);
      }
      throw new Error("Réponse serveur invalide. Vérifiez que tous les fichiers sont bien uploadés (api.php, includes/, config/).");
    }
    if (response.status === 401 && !["login", "register", "auth_status"].includes(action)) {
      showLoginScreen(payload.error || "Connexion requise.");
      throw new Error(payload.error || "Connexion requise.");
    }
    if (!response.ok) throw new Error(payload.error || "Erreur serveur.");
    return payload;
  } catch (err) {
    if (err.name === "AbortError") {
      throw new Error("Le serveur ne répond pas. Vérifiez la connexion MySQL ou l'hébergement PHP.");
    }
    throw err;
  } finally {
    clearTimeout(timeoutId);
  }
}

async function fetchBlob(url) {
  const response = await fetch(resolveAssetUrl(url), { cache: "no-store", credentials: "include" });
  if (response.status === 401) {
    showLoginScreen("Connexion requise.");
    throw new Error("Connexion requise.");
  }
  if (!response.ok) throw new Error("Fichier introuvable sur le serveur.");
  return response.blob();
}

function resolveAssetUrl(url) {
  if (!url) return url;
  if (/^https?:\/\//i.test(url)) return url;
  return new URL(url, window.location.href).href;
}

async function fetchText(url) {
  const response = await fetch(resolveAssetUrl(url), { cache: "no-store", credentials: "include" });
  if (response.status === 401) {
    showLoginScreen("Connexion requise.");
    throw new Error("Connexion requise.");
  }
  if (!response.ok) throw new Error("Fichier introuvable sur le serveur.");
  return response.text();
}

async function fetchCsvImportText(csvRecord) {
  const data = await apiRequest("get_csv_content", {
    projectId: requireProject(),
    query: { csv_id: csvRecord.id },
  });
  return data.content;
}

async function checkAuthStatus() {
  return apiRequest("auth_status");
}

async function logout() {
  try {
    await apiRequest("logout", { method: "POST", body: {} });
  } catch (e) {
    console.warn(e);
  }
  state.currentProject = null;
  state.managedProject = null;
  els.loginUsername.value = "";
  els.loginPassword.value = "";
  showLoginScreen();
}

function normalizeTemplate(tpl) {
  return {
    id: String(tpl.id),
    name: tpl.name,
    size: tpl.file_size || 0,
    type: tpl.mime_type || "application/pdf",
    addedAt: tpl.created_at || tpl.updated_at || "",
    fileUrl: tpl.file_url,
    calibration: tpl.calibration || null,
    blob: tpl.blob || null,
  };
}

function normalizeFont(font) {
  return {
    id: String(font.id),
    name: font.name,
    fileName: font.original_file_name,
    addedAt: font.created_at || "",
    fileUrl: font.file_url,
    blob: font.blob || null,
  };
}

function normalizeCsv(csv) {
  return {
    id: String(csv.id),
    original_file_name: csv.original_file_name,
    fileUrl: csv.file_url,
    delimiter_used: csv.delimiter_used || "",
    headers: csv.headers || null,
    row_count: Number(csv.row_count || 0),
    created_at: csv.created_at || "",
  };
}

async function dbSetSetting(key, value) {
  return apiRequest("set_setting", {
    method: "POST",
    body: { project_id: requireProject(), key, value },
  });
}

async function dbGetSetting(key) {
  const data = await apiRequest("get_setting", {
    projectId: requireProject(),
    query: { key },
  });
  return data.value;
}

async function apiRenameProject(projectId, name) {
  const data = await apiRequest("rename_project", {
    method: "POST",
    body: { project_id: Number(projectId), name },
  });
  return data.project;
}

async function apiDeleteProject(projectId) {
  return apiRequest("delete_project", {
    method: "POST",
    body: { project_id: Number(projectId) },
  });
}

async function apiDeleteProjects(projectIds) {
  return apiRequest("delete_projects", {
    method: "POST",
    body: { project_ids: projectIds.map((id) => Number(id)) },
  });
}

async function apiListCsvImports(projectId) {
  const data = await apiRequest("csv_imports", { projectId });
  return (data.csv_imports || []).map(normalizeCsv);
}

async function apiDeleteCsv(projectId, csvId) {
  return apiRequest("delete_csv", {
    method: "POST",
    body: { project_id: Number(projectId), csv_id: Number(csvId) },
  });
}

async function apiDeleteTemplate(projectId, templateId) {
  return apiRequest("delete_template", {
    method: "POST",
    body: { project_id: Number(projectId), template_id: Number(templateId) },
  });
}

async function apiUploadTemplate(projectId, file) {
  const formData = new FormData();
  formData.append("project_id", projectId);
  formData.append("file", file);
  const data = await apiRequest("upload_template", { method: "POST", formData, timeout: 120000 });
  return normalizeTemplate(data.template);
}

async function apiUploadCsv(projectId, file, meta = {}) {
  const formData = new FormData();
  formData.append("project_id", projectId);
  formData.append("file", file);
  if (meta.delimiter != null && meta.delimiter !== "") {
    formData.append("delimiter", String(meta.delimiter));
  }
  if (Array.isArray(meta.headers) && meta.headers.length) {
    formData.append("headers_json", JSON.stringify(meta.headers));
  }
  if (meta.row_count != null) {
    formData.append("row_count", String(meta.row_count));
  }
  const data = await apiRequest("upload_csv", { method: "POST", formData, timeout: 120000 });
  return normalizeCsv(data.csv);
}

async function dbAddCsv(file, meta = {}) {
  return apiUploadCsv(requireProject(), file, meta);
}

async function dbAddFont(file) {
  const formData = new FormData();
  formData.append("project_id", requireProject());
  formData.append("file", file);
  const data = await apiRequest("upload_font", { method: "POST", formData, timeout: 120000 });
  return normalizeFont(data.font);
}

async function dbGetAllFonts() {
  const data = await apiRequest("fonts", { projectId: requireProject() });
  const fonts = (data.fonts || []).map(normalizeFont);
  for (const font of fonts) {
    font.blob = await fetchBlob(font.fileUrl);
  }
  return fonts;
}

async function dbDeleteFont(id) {
  return apiRequest("delete_font", {
    method: "POST",
    body: { project_id: requireProject(), font_id: Number(id) },
  });
}

async function dbAddTemplate(file) {
  return apiUploadTemplate(requireProject(), file);
}

async function dbPut(record) {
  await apiRequest("save_calibration", {
    method: "POST",
    body: {
      project_id: requireProject(),
      template_id: Number(record.id),
      calibration: record.calibration,
    },
  });
  return record;
}

async function dbGetAll() {
  const data = await apiRequest("templates", { projectId: requireProject() });
  return (data.templates || []).map(normalizeTemplate);
}

async function dbGet(id) {
  let templates = state.templates;
  if (!templates.length) templates = await dbGetAll();
  const tpl = templates.find((item) => item.id === String(id));
  if (!tpl) return null;
  if (!tpl.blob) tpl.blob = await fetchBlob(tpl.fileUrl);
  return tpl;
}

/* ============================================================================
 *  PROJETS
 * ========================================================================== */
function updateSharingUi() {
  const on = state.sharingEnabled;
  if (els.accountInvitationsBtn) els.accountInvitationsBtn.hidden = !on;
  updateInvitationsBadge(state.pendingInvitations);
  updateInviteButtonVisibility();
}

function updateInvitationsBadge(count) {
  state.pendingInvitations = count || 0;
  const label = String(state.pendingInvitations > 99 ? "99+" : state.pendingInvitations);
  if (els.accountInvitationsBadge) {
    if (state.pendingInvitations > 0) {
      els.accountInvitationsBadge.hidden = false;
      els.accountInvitationsBadge.textContent = label;
    } else {
      els.accountInvitationsBadge.hidden = true;
    }
  }
}

function isProjectOwner(project) {
  if (!project) return false;
  if (project.my_role === "owner") return true;
  if (state.currentUser && project.owner_user_id != null) {
    return Number(project.owner_user_id) === Number(state.currentUser.id);
  }
  return false;
}

function isProjectViewer(project) {
  if (!project) return false;
  return project.my_role === "viewer";
}

function canEditProject(project) {
  if (!project) return true;
  if (project.can_edit === false) return false;
  if (project.can_edit === true) return true;
  return !isProjectViewer(project) && (isProjectOwner(project) || project.my_role === "editor" || project.my_role === "owner");
}

function memberRoleLabel(role) {
  if (role === "owner") return "Propriétaire";
  if (role === "viewer") return "Lecteur";
  if (role === "editor") return "Éditeur";
  return "Membre";
}

function applyProjectReadOnlyMode() {
  const viewer = state.currentProject && isProjectViewer(state.currentProject);
  document.body.classList.toggle("project-readonly", !!viewer);
  const disable = !!viewer;
  [
    els.csvBtn, els.importFontBtn, els.createGroupBtn,
    els.calClearBtn, els.calSaveBtn,
    els.manageAddCsvBtn, els.manageAddTemplateBtn,
  ].forEach((el) => { if (el) el.disabled = disable; });
  if (els.calOverlay) els.calOverlay.style.pointerEvents = disable ? "none" : "";
  if (els.appMain) els.appMain.setAttribute("aria-readonly", disable ? "true" : "false");
}

function clearProjectReadOnlyMode() {
  document.body.classList.remove("project-readonly");
  if (els.calOverlay) els.calOverlay.style.pointerEvents = "";
  if (els.appMain) els.appMain.removeAttribute("aria-readonly");
}

function updateEditorSubtitle() {
  const sub = els.currentProjectName?.parentElement?.querySelector(".subtitle");
  if (!sub || !state.currentProject) return;
  const tpl = state.templates.find((t) => t.id === state.cal.templateId);
  const roleHint = isProjectViewer(state.currentProject)
    ? " · lecture seule"
    : (state.currentProject.is_shared ? ` · ${memberRoleLabel(state.currentProject.my_role)}` : "");
  const tplLabel = tpl ? `Modèle « ${tpl.name} » — ` : "";
  sub.textContent = `${tplLabel}Importez les données, placez les champs, exportez le PDF.${roleHint}`;
}

function updateInviteButtonVisibility() {
  const show = state.sharingEnabled && state.currentProject && isProjectOwner(state.currentProject);
  if (els.inviteMemberBtn) els.inviteMemberBtn.hidden = !show;
  if (els.projectMembersInviteBtn) els.projectMembersInviteBtn.hidden = !show;
}

function updateProjectMembersSectionVisibility() {
  const inProject = !!(state.currentProject && els.appMain && !els.appMain.hidden);
  if (els.projectMembersSection) els.projectMembersSection.hidden = !inProject;
}

function renderMemberItemHtml(m, canManage) {
  const isOwner = m.role === "owner";
  const removeBtn = canManage && !isOwner
    ? `<button type="button" class="btn btn-ghost btn-sm" data-member-remove data-user-id="${m.user_id}">Retirer</button>`
    : "";
  const transferBtn = canManage && !isOwner
    ? `<button type="button" class="btn btn-ghost btn-sm" data-member-transfer data-user-id="${m.user_id}" data-username="${String(m.username).replace(/"/g, "")}">Transférer propriété</button>`
    : "";
  const roleControl = canManage && !isOwner
    ? `<select class="member-role-select" data-member-role data-user-id="${m.user_id}" aria-label="Rôle de ${escapeHtml(m.username)}">
        <option value="editor"${m.role === "editor" ? " selected" : ""}>Éditeur</option>
        <option value="viewer"${m.role === "viewer" ? " selected" : ""}>Lecteur</option>
      </select>`
    : `<span class="member-role ${m.role}">${escapeHtml(memberRoleLabel(m.role))}</span>`;
  const actions = (transferBtn || removeBtn)
    ? `<div class="member-actions">${transferBtn}${removeBtn}</div>`
    : "";
  return `
    <li class="member-item">
      <div class="member-meta">
        <strong>${escapeHtml(m.username)}</strong>
        ${roleControl}
      </div>
      ${actions}
    </li>`;
}

function renderPendingInviteHtml(inv, canManage) {
  const cancelBtn = canManage
    ? `<button type="button" class="btn btn-ghost btn-sm" data-invite-cancel data-invitation-id="${inv.id}">Annuler</button>`
    : "";
  return `
    <li class="member-item member-item-pending">
      <div class="member-meta member-pending-meta">
        <strong>${escapeHtml(inv.invitee_username)}</strong>
        <span>${escapeHtml(memberRoleLabel(inv.member_role))} · en attente</span>
      </div>
      ${cancelBtn}
    </li>`;
}

async function loadProjects() {
  els.projectStatus.textContent = "Chargement…";
  els.projectStatus.hidden = false;
  els.projectList.innerHTML = "";

  try {
    const data = await apiRequest("projects");
    state.sharingEnabled = !!data.sharing_enabled;
    updateInvitationsBadge(data.pending_invitations ?? 0);
    updateProjectMembersSectionVisibility();
    updateSharingUi();
    renderProjects(data.projects || []);
    if (state.expandedProjectId) {
      const expanded = state.cachedProjects.find((p) => String(p.id) === state.expandedProjectId);
      if (expanded) await refreshExpandedProjectTemplates(expanded);
      else state.expandedProjectId = null;
    }
  } catch (err) {
    console.error(err);
    els.projectStatus.textContent = "Impossible de charger les projets : " + err.message;
  }
}

function getDeletableProjects(projects = state.cachedProjects) {
  return projects.filter((p) => isProjectOwner(p));
}

function exitProjectSelectMode() {
  state.projectSelectMode = false;
  state.selectedProjectIds.clear();
  state.expandedProjectId = null;
  state.expandedProjectTemplates = [];
  state.expandedProjectLoading = false;
  state.expandedProjectError = "";
  if (els.projectsBulkBar) els.projectsBulkBar.hidden = true;
  if (els.projectsListToolbar) els.projectsListToolbar.hidden = false;
  if (els.projectsSelectAll) els.projectsSelectAll.checked = false;
  updateProjectsBulkUi();
  if (state.cachedProjects.length) renderProjects(state.cachedProjects);
}

function enterProjectSelectMode() {
  const deletable = getDeletableProjects();
  if (!deletable.length) {
    els.projectStatus.textContent = "Seuls vos projets (propriétaire) peuvent être supprimés.";
    els.projectStatus.hidden = false;
    return;
  }
  state.projectSelectMode = true;
  state.selectedProjectIds.clear();
  if (els.projectsBulkBar) els.projectsBulkBar.hidden = false;
  if (els.projectsListToolbar) els.projectsListToolbar.hidden = true;
  els.projectStatus.hidden = true;
  renderProjects(state.cachedProjects);
  updateProjectsBulkUi();
}

function updateProjectsBulkUi() {
  const count = state.selectedProjectIds.size;
  if (els.projectsBulkCount) {
    els.projectsBulkCount.textContent = count <= 1
      ? `${count} sélectionné`
      : `${count} sélectionnés`;
  }
  if (els.projectsBulkDeleteBtn) els.projectsBulkDeleteBtn.disabled = count === 0;

  const deletable = getDeletableProjects();
  const allSelected = deletable.length > 0
    && deletable.every((p) => state.selectedProjectIds.has(String(p.id)));
  if (els.projectsSelectAll) {
    els.projectsSelectAll.checked = allSelected;
    els.projectsSelectAll.indeterminate = count > 0 && !allSelected;
  }
}

function setProjectSelected(projectId, selected) {
  const id = String(projectId);
  if (selected) state.selectedProjectIds.add(id);
  else state.selectedProjectIds.delete(id);
  const tile = els.projectList?.querySelector(`.project-folder[data-project-id="${id}"]`);
  if (tile) {
    tile.classList.toggle("project-folder-selected", selected);
    const cb = tile.querySelector("[data-project-select]");
    if (cb) cb.checked = selected;
  }
  updateProjectsBulkUi();
}

function toggleSelectAllDeletable(checked) {
  getDeletableProjects().forEach((p) => setProjectSelected(p.id, checked));
}

async function deleteSelectedProjects() {
  const ids = [...state.selectedProjectIds];
  if (!ids.length) return;

  const names = state.cachedProjects
    .filter((p) => ids.includes(String(p.id)))
    .map((p) => p.name);
  const preview = names.length <= 3
    ? names.map((n) => `« ${n} »`).join(", ")
    : `${names.slice(0, 2).map((n) => `« ${n} »`).join(", ")} et ${names.length - 2} autre${names.length - 2 > 1 ? "s" : ""}`;

  if (!confirm(`Supprimer définitivement ${ids.length} projet${ids.length > 1 ? "s" : ""} et tous leurs fichiers ?\n\n${preview}`)) {
    return;
  }

  els.projectStatus.textContent = "Suppression en cours…";
  els.projectStatus.hidden = false;
  if (els.projectsBulkDeleteBtn) els.projectsBulkDeleteBtn.disabled = true;

  try {
    const data = await apiDeleteProjects(ids);
    exitProjectSelectMode();
    await loadProjects();
    const n = data.count ?? (data.deleted?.length ?? ids.length);
    els.projectStatus.textContent = `${n} projet${n > 1 ? "s" : ""} supprimé${n > 1 ? "s" : ""}.`;
    els.projectStatus.hidden = false;
    setTimeout(() => {
      if (!state.projectSelectMode && state.cachedProjects.length) els.projectStatus.hidden = true;
    }, 2500);
  } catch (err) {
    showError(err.message);
    els.projectStatus.textContent = err.message;
    els.projectStatus.hidden = false;
    updateProjectsBulkUi();
  }
}

async function fetchProjectTemplates(projectId) {
  const data = await apiRequest("templates", { projectId: String(projectId) });
  return (data.templates || []).map(normalizeTemplate);
}

function renderProjectExpandInner(project, templates, loading, error = "") {
  const canEdit = canEditProject(project);
  if (loading) {
    return `<div class="project-folder-contents"><p class="project-folder-hint">Chargement…</p></div>`;
  }
  if (error) {
    return `<div class="project-folder-contents"><p class="project-folder-error">${escapeHtml(error)}</p></div>`;
  }

  const files = templates.map((tpl) => {
    const zones = tpl.calibration && tpl.calibration.zones ? tpl.calibration.zones.length : 0;
    const meta = [
      zones ? `${zones} zone${zones > 1 ? "s" : ""}` : "non calibré",
      tpl.addedAt ? formatDate(tpl.addedAt) : "",
    ].filter(Boolean).join(" · ");
    return `
      <li>
        <button type="button" class="project-file" data-project-template-open="${tpl.id}" title="Ouvrir ce modèle">
          <span class="project-file-icon" aria-hidden="true">📄</span>
          <span class="project-file-name">${escapeHtml(tpl.name)}</span>
          <span class="project-file-meta">${escapeHtml(meta)}</span>
        </button>
      </li>`;
  }).join("");

  const newFile = canEdit
    ? `<li>
        <button type="button" class="project-file project-file-new" data-project-template-new title="Importer un PDF modèle">
          <span class="project-file-icon" aria-hidden="true">＋</span>
          <span class="project-file-name">nouveau</span>
          <span class="project-file-meta">Importer un PDF</span>
        </button>
      </li>`
    : "";

  if (!templates.length && !canEdit) {
    return `<div class="project-folder-contents"><p class="project-folder-hint">Ce répertoire ne contient aucun modèle PDF.</p></div>`;
  }

  return `
    <div class="project-folder-contents">
      <ul class="project-folder-files">
        ${files}
        ${newFile}
      </ul>
    </div>`;
}

function updateProjectExpandPanel(project) {
  const id = String(project.id);
  const tile = els.projectList?.querySelector(`.project-folder[data-project-id="${id}"]`);
  const panel = tile?.querySelector(".project-folder-expand");
  if (!panel) return;
  const isExpanded = state.expandedProjectId === id;
  panel.hidden = !isExpanded;
  if (!isExpanded) return;
  panel.innerHTML = renderProjectExpandInner(
    project,
    state.expandedProjectTemplates,
    state.expandedProjectLoading,
    state.expandedProjectError
  );
}

async function refreshExpandedProjectTemplates(project) {
  const id = String(project.id);
  if (state.expandedProjectId !== id) return;

  state.expandedProjectLoading = true;
  state.expandedProjectError = "";
  state.expandedProjectTemplates = [];
  updateProjectExpandPanel(project);

  try {
    const templates = await fetchProjectTemplates(id);
    if (state.expandedProjectId !== id) return;
    state.expandedProjectTemplates = templates;
    state.expandedProjectLoading = false;
    updateProjectExpandPanel(project);
  } catch (err) {
    if (state.expandedProjectId !== id) return;
    state.expandedProjectLoading = false;
    state.expandedProjectError = err.message || "Impossible de charger les modèles.";
    updateProjectExpandPanel(project);
  }
}

async function toggleProjectExpand(project) {
  const id = String(project.id);
  if (state.expandedProjectId === id) {
    state.expandedProjectId = null;
    state.expandedProjectTemplates = [];
    state.expandedProjectLoading = false;
    state.expandedProjectError = "";
    renderProjects(state.cachedProjects);
    return;
  }

  state.expandedProjectId = id;
  state.expandedProjectTemplates = [];
  state.expandedProjectLoading = true;
  state.expandedProjectError = "";
  renderProjects(state.cachedProjects);
  await refreshExpandedProjectTemplates(project);
}

function promptProjectTemplateUpload(projectId) {
  const project = state.cachedProjects.find((p) => String(p.id) === String(projectId));
  if (!project || !canEditProject(project)) return;
  state.templateUploadProjectId = String(projectId);
  if (els.projectTemplateUploadInput) els.projectTemplateUploadInput.click();
}

async function uploadTemplateToExpandedProject(projectId, file) {
  const project = state.cachedProjects.find((p) => String(p.id) === String(projectId));
  if (!project || !canEditProject(project)) return;

  if (!/\.pdf$/i.test(file.name) && file.type !== "application/pdf") {
    state.expandedProjectError = "Choisissez un fichier PDF.";
    updateProjectExpandPanel(project);
    return;
  }

  const wasEmpty = !state.expandedProjectTemplates.length;
  state.expandedProjectLoading = true;
  state.expandedProjectError = "";
  updateProjectExpandPanel(project);

  try {
    const tpl = await apiUploadTemplate(projectId, file);
    await refreshExpandedProjectTemplates(project);
    if (wasEmpty && state.expandedProjectId === String(projectId)) {
      await openProject(project, tpl.id);
    }
  } catch (err) {
    state.expandedProjectLoading = false;
    state.expandedProjectError = err.message || "Impossible d'ajouter le modèle.";
    updateProjectExpandPanel(project);
  }
}

function renderProjects(projects) {
  state.cachedProjects = projects;
  const selectMode = state.projectSelectMode;
  const deletableCount = getDeletableProjects(projects).length;

  if (els.projectsListToolbar) {
    els.projectsListToolbar.hidden = selectMode || !projects.length || deletableCount === 0;
  }

  if (!projects.length) {
    exitProjectSelectMode();
    state.expandedProjectId = null;
    els.projectStatus.textContent = "Aucun répertoire — créez-en un avec le champ ci-dessus.";
    els.projectStatus.hidden = false;
    els.projectList.innerHTML = "";
    return;
  }

  if (!selectMode) els.projectStatus.hidden = true;

  els.projectList.innerHTML = projects.map((project) => {
    const date = project.updated_at ? formatDate(project.updated_at) : "Nouveau";
    const shared = project.is_shared || (project.my_role && project.my_role !== "owner");
    const owner = shared && project.owner_username
      ? `<span class="project-folder-shared">Partagé · ${escapeHtml(project.owner_username)}</span>`
      : (!shared && project.owner_username
        ? `<span class="project-folder-owner">${escapeHtml(project.owner_username)}</span>`
        : "");
    const role = project.my_role || (shared ? "editor" : "owner");
    const roleBadge = shared && role === "viewer"
      ? `<span class="project-folder-role viewer">Lecteur</span>`
      : (shared && role === "editor" ? `<span class="project-folder-role editor">Éditeur</span>` : "");
    const canDelete = isProjectOwner(project);
    const selected = state.selectedProjectIds.has(String(project.id));
    const expanded = state.expandedProjectId === String(project.id);
    const checkHtml = selectMode && canDelete
      ? `<label class="project-folder-check" title="Sélectionner pour suppression">
          <input type="checkbox" data-project-select value="${project.id}" ${selected ? "checked" : ""} />
        </label>`
      : "";
    const actionsHtml = selectMode
      ? ""
      : `<div class="project-folder-actions">
          <button type="button" class="btn btn-ghost btn-small-inline" data-project-duplicate title="Dupliquer le répertoire">⎘</button>
          <button type="button" class="btn btn-ghost btn-small-inline" data-project-manage title="Fichiers et paramètres">⋯</button>
        </div>`;
    const openTag = selectMode && canDelete ? "div" : "button";
    const openAttrs = selectMode && canDelete
      ? `class="project-folder-toggle project-folder-toggle-select"`
      : `type="button" class="project-folder-toggle" data-project-toggle aria-expanded="${expanded ? "true" : "false"}"`;

    const expandHtml = selectMode
      ? ""
      : `<div class="project-folder-expand" ${expanded ? "" : "hidden"}>${expanded
        ? renderProjectExpandInner(
          project,
          state.expandedProjectTemplates,
          state.expandedProjectLoading,
          state.expandedProjectError
        )
        : ""}</div>`;

    const folderIcon = expanded ? "📂" : "📁";
    const templateCount = expanded && !state.expandedProjectLoading
      ? state.expandedProjectTemplates.length
      : null;
    const countLabel = templateCount != null
      ? `${templateCount} modèle${templateCount > 1 ? "s" : ""}`
      : "Répertoire";

    return `
      <article class="project-folder${selected ? " project-folder-selected" : ""}${selectMode ? " project-folder-select-mode" : ""}${expanded ? " project-folder-expanded" : ""}" data-project-id="${project.id}" data-project-name="${escapeHtml(project.name)}" data-project-role="${escapeHtml(role)}" data-owner-id="${project.owner_user_id ?? ""}" data-can-edit="${canEditProject(project) ? "1" : "0"}" data-can-delete="${canDelete ? "1" : "0"}">
        <div class="project-folder-row">
          ${checkHtml}
          <${openTag} ${openAttrs}>
            <span class="project-folder-icon" aria-hidden="true">${folderIcon}</span>
            <span class="project-folder-info">
              <span class="project-folder-name">${escapeHtml(project.name)}</span>
              <span class="project-folder-meta">${escapeHtml(countLabel)} · ${escapeHtml(date)}</span>
              <span class="project-folder-badges">${owner}${roleBadge}</span>
            </span>
          </${openTag}>
          ${actionsHtml}
        </div>
        ${expandHtml}
      </article>`;
  }).join("");
}

async function createProject(name) {
  const data = await apiRequest("create_project", {
    method: "POST",
    body: { name },
  });
  const project = {
    ...data.project,
    my_role: "owner",
    is_shared: false,
    can_edit: true,
    owner_user_id: state.currentUser?.id ?? null,
  };
  await loadProjects();
  state.expandedProjectId = String(project.id);
  renderProjects(state.cachedProjects);
  await refreshExpandedProjectTemplates(project);
}

async function duplicateProject(project) {
  if (!project?.id) return;
  const options = await openDuplicateProjectModal(project);
  if (!options) return;

  els.projectStatus.textContent = "Duplication en cours…";
  els.projectStatus.hidden = false;
  try {
    const data = await apiRequest("duplicate_project", {
      method: "POST",
      body: {
        project_id: Number(project.id),
        name: options.name,
        copy_members: options.copyMembers,
        copy_chat: options.copyChat,
      },
    });
    const copy = {
      ...data.project,
      my_role: "owner",
      is_shared: false,
      can_edit: true,
      owner_user_id: state.currentUser?.id ?? null,
    };
    await loadProjects();
    state.expandedProjectId = String(copy.id);
    renderProjects(state.cachedProjects);
    await refreshExpandedProjectTemplates(copy);
    const parts = [`« ${options.name} » créé`];
    if (data.project?.copy_members && (data.project.copied_members ?? 0) > 0) {
      parts.push(`${data.project.copied_members} membre(s) copié(s)`);
    }
    if (data.project?.chat_enabled) {
      parts.push("discussion par modèle activée");
    } else if (data.project?.copy_members) {
      parts.push("invitez un membre pour activer la discussion");
    }
    els.projectStatus.textContent = parts.join(" — ") + ".";
    els.projectStatus.hidden = false;
  } catch (err) {
    showError(err.message);
    await loadProjects();
  }
}

async function openProject(project, templateId) {
  if (!templateId) {
    showError("Choisissez un modèle PDF dans le répertoire du projet.");
    return;
  }

  const token = state.projectToken + 1;
  state.projectToken = token;
  state.currentProject = {
    id: String(project.id),
    name: project.name,
    my_role: project.my_role || "owner",
    owner_user_id: project.owner_user_id != null ? Number(project.owner_user_id) : null,
    is_shared: !!(project.is_shared || ["member", "editor", "viewer"].includes(project.my_role)),
    can_edit: project.can_edit !== undefined ? !!project.can_edit : canEditProject(project),
  };
  resetWorkspace();

  els.currentProjectName.textContent = project.name;
  updateEditorSubtitle();
  updateInviteButtonVisibility();
  updateProjectMembersSectionVisibility();
  applyProjectReadOnlyMode();
  els.projectScreen.hidden = true;
  els.appHeader.hidden = false;
  els.appMain.hidden = false;

  await loadCustomFonts();
  if (!isActiveProject(token)) return;

  await loadProjectTemplates(token);
  if (!isActiveProject(token)) return;

  const csvImports = await populateCsvUI(token);
  if (!isActiveProject(token)) return;

  try {
    const saved = await dbGetSetting("lastCsv");
    if (!isActiveProject(token)) return;
    if (saved && Array.isArray(saved.headers) && saved.headers.length) {
      if (saved.csvRecord?.id) {
        state.selectedCsvId = String(saved.csvRecord.id);
        renderCsvUI();
      }
      applyCsvData(saved.headers, saved.rows || [], saved.fileName || "données.csv", false, saved.csvRecord || null);
    } else if (csvImports.length && !state.selectedCsvId) {
      await loadCsvImport(csvImports[0].id, token);
    }
  } catch (e) { console.warn("Restauration CSV impossible", e); }

  if (!isActiveProject(token)) return;
  await loadCalTemplate(String(templateId), token);

  if (!isActiveProject(token)) return;
  updateProjectMembersSectionVisibility();
  await refreshProjectMembersPanel();
}

function showProjectMenu() {
  state.projectToken += 1;
  state.currentProject = null;
  state.expandedProjectId = null;
  state.expandedProjectTemplates = [];
  state.expandedProjectLoading = false;
  state.expandedProjectError = "";
  state.projectMemberCount = 0;
  state.templateChatEnabled = false;
  if (state.projectSelectMode) exitProjectSelectMode();
  clearProjectReadOnlyMode();
  updateProjectMembersSectionVisibility();
  resetWorkspace();
  els.appHeader.hidden = true;
  els.appMain.hidden = true;
  els.projectScreen.hidden = false;
  updateChatUi();
  loadProjects();
}

function normalizeProjectFromTile(el) {
  const article = el?.closest?.(".project-folder") || el;
  if (!article?.dataset?.projectId) return null;
  return {
    id: article.dataset.projectId,
    name: article.dataset.projectName || "Projet",
    my_role: article.dataset.projectRole || "owner",
    owner_user_id: article.dataset.ownerId ? Number(article.dataset.ownerId) : null,
    is_shared: (article.dataset.projectRole || "owner") !== "owner",
    can_edit: article.dataset.canEdit !== "0",
  };
}

async function openProjectManager(project) {
  state.managedProject = {
    id: String(project.id),
    name: project.name,
    my_role: project.my_role || "owner",
    owner_user_id: project.owner_user_id != null ? Number(project.owner_user_id) : null,
  };
  const isOwner = isProjectOwner(state.managedProject);
  els.projectManageTitle.textContent = `Modifier « ${project.name} »`;
  els.manageProjectNameInput.value = project.name;
  if (els.manageOwnerSection) els.manageOwnerSection.hidden = !isOwner;
  if (els.manageMembersSection) els.manageMembersSection.hidden = !state.sharingEnabled;
  if (els.manageInviteBtn) els.manageInviteBtn.hidden = !isOwner;
  if (els.manageDuplicateProjectBtn) els.manageDuplicateProjectBtn.disabled = false;
  if (els.manageAddCsvBtn) els.manageAddCsvBtn.disabled = !canEditProject(state.managedProject);
  if (els.manageAddTemplateBtn) els.manageAddTemplateBtn.disabled = !canEditProject(state.managedProject);
  els.projectManageStatus.textContent = "Chargement des fichiers...";
  els.projectManageStatus.hidden = false;
  els.manageCsvList.innerHTML = "";
  els.manageTemplateList.innerHTML = "";
  els.manageMembersList.innerHTML = "";
  els.projectManageModal.hidden = false;
  await refreshProjectManager();
  if (state.sharingEnabled) await loadProjectMembers(state.managedProject.id, isOwner);
}

function closeProjectManager() {
  state.managedProject = null;
  els.projectManageModal.hidden = true;
  els.projectManageStatus.textContent = "";
}

async function refreshProjectManager() {
  if (!state.managedProject) return;
  const projectId = state.managedProject.id;
  try {
    const [csvImports, templates] = await Promise.all([
      apiListCsvImports(projectId),
      apiRequest("templates", { projectId }).then((data) => (data.templates || []).map(normalizeTemplate)),
    ]);

    if (!state.managedProject || state.managedProject.id !== projectId) return;
    renderManageCsvList(csvImports);
    renderManageTemplateList(templates);
    els.projectManageStatus.hidden = true;
  } catch (err) {
    console.error(err);
    els.projectManageStatus.textContent = "Impossible de charger les fichiers : " + err.message;
    els.projectManageStatus.hidden = false;
  }
}

function renderManageCsvList(csvImports) {
  if (!csvImports.length) {
    els.manageCsvList.innerHTML = `<div class="manage-empty">Aucun fichier CSV/JSON enregistré.</div>`;
    return;
  }

  const canEdit = canEditProject(state.managedProject);
  els.manageCsvList.innerHTML = csvImports.map((csv) => `
    <div class="manage-row">
      <span>
        <strong>${escapeHtml(csv.original_file_name)}</strong>
        <span>${csv.row_count || 0} ligne${Number(csv.row_count) > 1 ? "s" : ""} · ${formatDate(csv.created_at)}</span>
      </span>
      ${canEdit ? `<button type="button" class="btn btn-danger btn-small-inline" data-delete-csv="${csv.id}">Supprimer</button>` : ""}
    </div>
  `).join("");
}

function renderManageTemplateList(templates) {
  if (!templates.length) {
    els.manageTemplateList.innerHTML = `<div class="manage-empty">Aucun modèle PDF enregistré.</div>`;
    return;
  }

  const canEdit = canEditProject(state.managedProject);
  els.manageTemplateList.innerHTML = templates.map((tpl) => {
    const zones = tpl.calibration && tpl.calibration.zones ? tpl.calibration.zones.length : 0;
    return `
      <div class="manage-row">
        <span>
          <strong>${escapeHtml(tpl.name)}</strong>
          <span>${zones} zone${zones > 1 ? "s" : ""} placée${zones > 1 ? "s" : ""} · ${formatDate(tpl.created_at || tpl.addedAt)}</span>
        </span>
        ${canEdit ? `<button type="button" class="btn btn-danger btn-small-inline" data-delete-template="${tpl.id}">Supprimer</button>` : ""}
      </div>
    `;
  }).join("");
}

function resetWorkspace() {
  state.csvImports = [];
  state.selectedCsvId = null;
  state.templates = [];
  state.headers = [];
  state.rows = [];
  state.fileName = "";
  state.query = "";
  state.customFonts = [];
  state.groups = [];
  state.cal = { templateId: null, zones: [], selectedColumn: null, pageW: 0, pageH: 0 };

  els.csvStatus.hidden = true;
  els.csvStatus.textContent = "";
  els.csvBtn.textContent = "Importer CSV ou JSON";
  els.csvSelect.innerHTML = `<option value="">— aucun fichier —</option>`;
  if (els.csvStrip) { els.csvStrip.innerHTML = ""; els.csvStrip.hidden = true; }
  els.noCsvs.hidden = false;
  els.searchInput.value = "";
  els.dataDetails.hidden = true;
  els.fileName.textContent = "";
  els.rowCount.textContent = "";
  els.table.querySelector("thead").innerHTML = "";
  els.table.querySelector("tbody").innerHTML = "";
  els.customFontsList.innerHTML = "";
  els.calEditor.hidden = true;
  els.calPlaceholder.hidden = false;
  els.calOverlay.innerHTML = "";
  updateCalStatus();
  hideError();
}

/* ============================================================================
 *  ANALYSE CSV
 * ========================================================================== */
function detectDelimiter(text) {
  const firstLine = text.split(/\r?\n/)[0] || "";
  const candidates = [",", ";", "\t", "|"];
  let best = ",", bestCount = -1;
  for (const d of candidates) {
    const count = countOutsideQuotes(firstLine, d);
    if (count > bestCount) { bestCount = count; best = d; }
  }
  return best;
}
function countOutsideQuotes(line, delim) {
  let inQuotes = false, count = 0;
  for (let i = 0; i < line.length; i++) {
    const c = line[i];
    if (c === '"') inQuotes = !inQuotes;
    else if (c === delim && !inQuotes) count++;
  }
  return count;
}
function parseCSV(text, delimiter) {
  if (text.charCodeAt(0) === 0xfeff) text = text.slice(1);
  const rows = [];
  let field = "", row = [], inQuotes = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i], next = text[i + 1];
    if (inQuotes) {
      if (c === '"') { if (next === '"') { field += '"'; i++; } else inQuotes = false; }
      else field += c;
      continue;
    }
    if (c === '"') inQuotes = true;
    else if (c === delimiter) { row.push(field); field = ""; }
    else if (c === "\n") { row.push(field); rows.push(row); field = ""; row = []; }
    else if (c === "\r") { /* ignoré */ }
    else field += c;
  }
  if (field.length > 0 || row.length > 0) { row.push(field); rows.push(row); }
  return rows.filter((r) => r.some((v) => v.trim() !== ""));
}

/* ============================================================================
 *  IMPORT CSV
 * ========================================================================== */
function parseCsvText(text) {
  const delimiter = detectDelimiter(text);
  const matrix = parseCSV(text, delimiter);
  if (matrix.length === 0) throw new Error("Le fichier est vide.");

  const headers = matrix[0].map((h, i) => h.trim() || `Colonne ${i + 1}`);
  const rows = matrix.slice(1).map((cells) => {
    const obj = {};
    headers.forEach((h, i) => { obj[h] = (cells[i] !== undefined ? cells[i] : "").trim(); });
    return obj;
  });

  return { delimiter, headers, rows };
}

function isJsonDataFile(fileName) {
  return /\.json$/i.test(fileName || "");
}

function isSupportedDataFile(file) {
  if (!file) return false;
  const name = file.name || "";
  if (isJsonDataFile(name) || file.type === "application/json") return true;
  return /\.csv$/i.test(name) || file.type === "text/csv" || file.type === "text/plain" || file.type === "";
}

function jsonCellToString(value) {
  if (value === null || value === undefined) return "";
  if (typeof value === "object") return JSON.stringify(value);
  return String(value);
}

function normalizeJsonRow(row, index) {
  if (row === null || typeof row !== "object" || Array.isArray(row)) {
    throw new Error(`Ligne ${index + 1} : chaque entrée doit être un objet (clés = colonnes).`);
  }
  const out = {};
  for (const [key, value] of Object.entries(row)) {
    const col = String(key).trim();
    if (!col) continue;
    out[col] = jsonCellToString(value);
  }
  return out;
}

function parseJsonText(text) {
  let parsed;
  try {
    parsed = JSON.parse(text);
  } catch (e) {
    throw new Error("JSON invalide : " + e.message);
  }

  let rawRows = [];
  if (Array.isArray(parsed)) {
    rawRows = parsed;
  } else if (parsed && typeof parsed === "object") {
    if (Array.isArray(parsed.rows)) rawRows = parsed.rows;
    else if (Array.isArray(parsed.data)) rawRows = parsed.data;
    else if (Array.isArray(parsed.items)) rawRows = parsed.items;
    else if (Array.isArray(parsed.records)) rawRows = parsed.records;
    else throw new Error("Format JSON non reconnu. Utilisez un tableau d'objets ou { \"rows\": [ ... ] }.");
  } else {
    throw new Error("Le fichier JSON doit contenir un tableau ou un objet avec un tableau rows/data.");
  }

  if (!rawRows.length) throw new Error("Le fichier JSON ne contient aucune ligne.");

  const rows = rawRows.map((row, i) => normalizeJsonRow(row, i));
  const headerSet = new Set();
  rows.forEach((row) => Object.keys(row).forEach((k) => headerSet.add(k)));
  if (!headerSet.size) throw new Error("Aucune colonne trouvée dans le JSON.");

  const headers = Object.keys(rows[0]);
  for (const key of headerSet) {
    if (!headers.includes(key)) headers.push(key);
  }
  rows.forEach((row) => {
    headers.forEach((h) => {
      if (!(h in row)) row[h] = "";
    });
  });

  return { delimiter: "json", headers, rows };
}

function parseDataText(text, fileName) {
  if (isJsonDataFile(fileName)) return parseJsonText(text);
  return parseCsvText(text);
}

function formatDelimiterLabel(delimiter) {
  if (delimiter === "json") return "JSON";
  if (delimiter === "\t") return "tabulation";
  if (delimiter === ";") return "point-virgule";
  if (delimiter === ",") return "virgule";
  return delimiter || "auto";
}

let csvPreviewResolve = null;

function closeCsvPreviewModal(confirmed) {
  if (els.csvPreviewModal) els.csvPreviewModal.hidden = true;
  if (csvPreviewResolve) {
    csvPreviewResolve(!!confirmed);
    csvPreviewResolve = null;
  }
}

function showCsvPreviewModal(file, parsed) {
  if (!els.csvPreviewModal) return Promise.resolve(true);

  const previewRows = parsed.rows.slice(0, 5);
  const cols = parsed.headers.length ? parsed.headers : Object.keys(previewRows[0] || {});
  const head = cols.map((h) => `<th>${escapeHtml(h)}</th>`).join("");
  const body = previewRows.length
    ? previewRows.map((row) => `<tr>${cols.map((h) => `<td>${escapeHtml(String(row[h] ?? ""))}</td>`).join("")}</tr>`).join("")
    : `<tr><td colspan="${Math.max(cols.length, 1)}">Aucune ligne de données</td></tr>`;

  if (els.csvPreviewMeta) {
    els.csvPreviewMeta.textContent =
      `${file.name} · ${parsed.rows.length} ligne(s) · ${cols.length} colonne(s) · séparateur : ${formatDelimiterLabel(parsed.delimiter)}`;
  }
  if (els.csvPreviewTableWrap) {
    els.csvPreviewTableWrap.innerHTML =
      `<table class="csv-preview-table"><thead><tr>${head}</tr></thead><tbody>${body}</tbody></table>`;
  }

  els.csvPreviewModal.hidden = false;
  return new Promise((resolve) => {
    csvPreviewResolve = resolve;
  });
}

async function importCsvFileToProject(projectId, file, statusEl = null) {
  const text = await file.text();
  const parsed = parseDataText(text, file.name);
  const confirmed = await showCsvPreviewModal(file, parsed);
  if (!confirmed) return null;

  const kind = isJsonDataFile(file.name) ? "JSON" : "CSV";
  if (statusEl) {
    statusEl.textContent = `Envoi du fichier ${kind} au serveur...`;
    statusEl.hidden = false;
  }

  const csvRecord = await apiUploadCsv(projectId, file, {
    delimiter: parsed.delimiter,
    headers: parsed.headers,
    row_count: parsed.rows.length,
  });
  csvRecord.delimiter = parsed.delimiter;
  csvRecord.headers = parsed.headers;
  csvRecord.row_count = parsed.rows.length;

  return { csvRecord, parsed, kind };
}

let duplicateResolve = null;

function closeDuplicateProjectModal(result) {
  if (els.duplicateProjectModal) els.duplicateProjectModal.hidden = true;
  if (duplicateResolve) {
    duplicateResolve(result);
    duplicateResolve = null;
  }
}

function openDuplicateProjectModal(project) {
  if (!els.duplicateProjectModal) {
    const name = prompt("Nom du nouveau projet :", `${project.name} (copie)`);
    if (name === null) return Promise.resolve(null);
    const trimmed = name.trim();
    return Promise.resolve(trimmed ? { name: trimmed, copyMembers: true, copyChat: true } : null);
  }

  if (els.duplicateProjectName) els.duplicateProjectName.value = `${project.name} (copie)`;
  if (els.duplicateCopyMembers) els.duplicateCopyMembers.checked = true;
  if (els.duplicateCopyChat) {
    els.duplicateCopyChat.checked = true;
    els.duplicateCopyChat.disabled = false;
  }
  els.duplicateProjectModal.hidden = false;
  els.duplicateProjectName?.focus();
  els.duplicateProjectName?.select();

  return new Promise((resolve) => {
    duplicateResolve = resolve;
  });
}

function memberPanelProjectId() {
  return state.currentProject?.id || state.managedProject?.id;
}

async function handleDataFile(file) {
  hideError();
  if (!file) return;
  if (!isSupportedDataFile(file)) {
    showError(`« ${file.name} » : format non pris en charge (CSV ou JSON attendu).`);
    return;
  }

  try {
    const result = await importCsvFileToProject(requireProject(), file, els.csvStatus);
    if (!result) {
      els.csvStatus.hidden = true;
      return;
    }
    const { csvRecord, parsed } = result;
    state.csvImports = [csvRecord, ...state.csvImports.filter((csv) => csv.id !== csvRecord.id)];
    state.selectedCsvId = csvRecord.id;
    renderCsvUI();
    applyCsvData(parsed.headers, parsed.rows, file.name, true, csvRecord);
  } catch (err) {
    console.error(err);
    showError("Impossible d'importer ce fichier : " + err.message);
    els.csvStatus.hidden = true;
  }
}

async function populateCsvUI(token = state.projectToken) {
  let csvImports = [];
  try { csvImports = await apiListCsvImports(requireProject()); } catch (err) { console.error(err); }
  if (!isActiveProject(token)) return [];
  state.csvImports = csvImports;
  renderCsvUI();
  return csvImports;
}

function renderCsvUI() {
  const csvImports = state.csvImports;
  els.noCsvs.hidden = csvImports.length > 0;
  els.csvSelect.innerHTML = csvImports.length
    ? csvImports.map((csv) => `<option value="${csv.id}">${escapeHtml(csv.original_file_name)}</option>`).join("")
    : `<option value="">— aucun CSV —</option>`;

  if (state.selectedCsvId) els.csvSelect.value = state.selectedCsvId;
  else if (csvImports.length) els.csvSelect.value = csvImports[0].id;

  if (els.csvStrip) {
    els.csvStrip.hidden = csvImports.length === 0;
    els.csvStrip.innerHTML = csvImports.map((csv) => {
      const active = csv.id === state.selectedCsvId ? " active" : "";
      const icon = isJsonDataFile(csv.original_file_name) ? "📋" : "📄";
      return `<span class="tpl-chip${active}" data-csv-id="${csv.id}">${icon} ${escapeHtml(csv.original_file_name)}</span>`;
    }).join("");
  }
}

async function loadCsvImport(id, token = state.projectToken) {
  hideError();
  if (!id) return;
  const csvRecord = state.csvImports.find((csv) => csv.id === String(id));
  if (!csvRecord) { showError("Fichier de données introuvable."); return; }

  try {
    els.csvStatus.textContent = "Chargement des données depuis le serveur...";
    els.csvStatus.hidden = false;
    const text = await fetchCsvImportText(csvRecord);
    if (!isActiveProject(token)) return;
    const { delimiter, headers, rows } = parseDataText(text, csvRecord.original_file_name);
    csvRecord.delimiter = delimiter;
    csvRecord.headers = headers;
    csvRecord.row_count = rows.length;
    state.selectedCsvId = csvRecord.id;
    renderCsvUI();
    applyCsvData(headers, rows, csvRecord.original_file_name, true, csvRecord);
  } catch (err) {
    console.error(err);
    showError("Impossible de charger ce fichier : " + err.message);
  }
}

function applyCsvData(headers, rows, fileName, persist, csvRecord = null) {
  state.headers = headers;
  state.rows = rows;
  state.fileName = fileName;
  state.query = "";
  els.searchInput.value = "";

  els.csvStatus.textContent = `✓ ${fileName} — ${rows.length} ligne${rows.length > 1 ? "s" : ""}, ${headers.length} colonne${headers.length > 1 ? "s" : ""}`;
  els.csvStatus.hidden = false;
  els.csvBtn.textContent = "Changer de fichier";

  els.dataDetails.hidden = false;
  els.fileName.textContent = fileName;
  renderTable();
  renderColumnList();
  updateCalStatus();

  if (persist) dbSetSetting("lastCsv", { headers, rows, fileName, csvRecord }).catch((e) => console.warn("Sauvegarde CSV impossible", e));
}

/* ============================================================================
 *  MODÈLES (chargement interne — sélection via répertoires projets)
 * ========================================================================== */
async function loadProjectTemplates(token = state.projectToken) {
  let templates = [];
  try { templates = await dbGetAll(); } catch (err) { console.error(err); }
  if (!isActiveProject(token)) return [];
  state.templates = templates;
  return templates;
}

async function loadCalTemplate(id, token = state.projectToken) {
  hideError();
  if (!id) { return; }
  let tpl = null;
  try {
    tpl = await dbGet(id);
  } catch (err) {
    console.error(err);
    showError("Impossible de charger le PDF du modèle : " + err.message);
    return;
  }
  if (!isActiveProject(token)) return;
  if (!tpl) { showError("Modèle introuvable."); return; }

  await activateTemplate(tpl, token);
}

async function activateTemplate(tpl, token = state.projectToken) {
  if (!isActiveProject(token)) return;
  if (!tpl.blob && tpl.fileUrl) {
    tpl.blob = await fetchBlob(tpl.fileUrl);
  }
  const id = String(tpl.id);
  state.cal.templateId = id;
  state.cal.selectedColumn = null;
  state.cal.zones = (tpl.calibration && Array.isArray(tpl.calibration.zones))
    ? tpl.calibration.zones.map((z) => ({ font: DEFAULT_FONT, size: null, ...z, type: z.type || (isBarcodeColumn(z.col) ? "barcode" : "text") }))
    : [];
  state.groups = (tpl.calibration && Array.isArray(tpl.calibration.groups))
    ? tpl.calibration.groups.map((g) => ({ id: g.id, name: g.name || "", sep: g.sep != null ? g.sep : " ", cols: Array.isArray(g.cols) ? g.cols.slice() : [] }))
    : [];
  if (tpl.calibration && tpl.calibration.sheet) {
    applySheetSettingsToUi({
      format: tpl.calibration.sheet.format || "A4",
      orientation: tpl.calibration.sheet.orientation || "portrait",
      marginMm: tpl.calibration.sheet.marginMm != null ? tpl.calibration.sheet.marginMm : 5,
      gapMm: tpl.calibration.sheet.gapMm != null ? tpl.calibration.sheet.gapMm : 2,
    });
  } else {
    applySheetSettingsToUi({ format: "A4", orientation: "portrait", marginMm: 5, gapMm: 2 });
  }

  els.calPlaceholder.hidden = true;
  els.calEditor.hidden = false;
  updateEditorSubtitle();

  await renderCalPdf(tpl);
  if (!isActiveProject(token)) return;
  renderColumnList();
  renderZones();
  updateCalStatus();
  renderSheetPreview();
  syncTemplateChatAfterTemplateChange();
}

/* ============================================================================
 *  CALIBRATION
 * ========================================================================== */
const MM_TO_PT = 72 / 25.4;
const SHEET_FORMATS = {
  A4: { w: 210, h: 297, label: "A4" },
  A3: { w: 297, h: 420, label: "A3" },
  A2: { w: 420, h: 594, label: "A2" },
  A1: { w: 594, h: 841, label: "A1" },
};

function mmToPt(mm) { return mm * MM_TO_PT; }
function ptToMm(pt) { return pt / MM_TO_PT; }

function readSheetSettingsFromUi() {
  state.sheet.format = els.sheetFormat?.value || "A4";
  state.sheet.orientation = els.sheetOrientation?.value === "landscape" ? "landscape" : "portrait";
  state.sheet.marginMm = clamp(parseFloat(els.sheetMargin?.value) || 5, 0, 50);
  state.sheet.gapMm = clamp(parseFloat(els.sheetGap?.value) || 2, 0, 30);
}

function applySheetSettingsToUi(sheet) {
  if (!sheet || !els.sheetFormat) return;
  if (SHEET_FORMATS[sheet.format]) els.sheetFormat.value = sheet.format;
  els.sheetOrientation.value = sheet.orientation === "landscape" ? "landscape" : "portrait";
  els.sheetMargin.value = String(sheet.marginMm != null ? sheet.marginMm : 5);
  els.sheetGap.value = String(sheet.gapMm != null ? sheet.gapMm : 2);
  Object.assign(state.sheet, sheet);
}

function computeSheetLayout() {
  const fmt = SHEET_FORMATS[state.sheet.format] || SHEET_FORMATS.A4;
  let sw = fmt.w;
  let sh = fmt.h;
  if (state.sheet.orientation === "landscape") [sw, sh] = [sh, sw];
  const sheetW = mmToPt(sw);
  const sheetH = mmToPt(sh);
  const lw = state.cal.labelWPt;
  const lh = state.cal.labelHPt;
  if (!lw || !lh) return { error: "Dimensions du modèle inconnues — rechargez le modèle PDF." };
  const m = mmToPt(state.sheet.marginMm);
  const g = mmToPt(state.sheet.gapMm);
  const usableW = sheetW - 2 * m;
  const usableH = sheetH - 2 * m;
  if (usableW < lw - 0.5 || usableH < lh - 0.5) {
    return {
      error: `L'étiquette (${ptToMm(lw).toFixed(1)} × ${ptToMm(lh).toFixed(1)} mm) ne tient pas sur une feuille ${fmt.label} avec ces marges.`,
      sheetW, sheetH, lw, lh, fmt,
    };
  }
  const cols = Math.max(1, Math.floor((usableW + g) / (lw + g)));
  const rows = Math.max(1, Math.floor((usableH + g) / (lh + g)));
  const perPage = cols * rows;
  const gridW = cols * lw + (cols - 1) * g;
  const gridH = rows * lh + (rows - 1) * g;
  const startX = m + (usableW - gridW) / 2;
  const startY = m + (usableH - gridH) / 2;
  const positions = [];
  for (let r = 0; r < rows; r++) {
    for (let c = 0; c < cols; c++) {
      positions.push({
        x: startX + c * (lw + g),
        y: startY + (rows - 1 - r) * (lh + g),
      });
    }
  }
  return { sheetW, sheetH, lw, lh, cols, rows, perPage, positions, fmt, aspect: sw / sh };
}

function renderSheetPreview() {
  if (!els.sheetPreviewGrid) return;
  readSheetSettingsFromUi();
  const layout = computeSheetLayout();
  const fmtLabel = (layout.fmt && layout.fmt.label) || state.sheet.format;
  const canExport = state.cal.zones.length > 0 && state.headers.length > 0 && !layout.error && layout.perPage > 0;

  if (els.sheetExportBtn) {
    els.sheetExportBtn.disabled = !canExport;
    els.sheetExportBtn.textContent = `Exporter en format ${fmtLabel}`;
  }

  if (layout.error) {
    els.sheetPreviewGrid.innerHTML = "";
    if (els.sheetPreviewPage) els.sheetPreviewPage.style.aspectRatio = String(layout.aspect || (210 / 297));
    els.sheetPreviewHint.textContent = layout.error;
    els.sheetPreviewHint.classList.add("warn");
    els.sheetStats.textContent = "Ajustez le format, l'orientation ou les marges, ou utilisez un modèle plus petit.";
    return;
  }

  els.sheetPreviewHint.classList.remove("warn");
  if (els.sheetPreviewPage) els.sheetPreviewPage.style.aspectRatio = String(layout.aspect);
  els.sheetPreviewGrid.style.gridTemplateColumns = `repeat(${layout.cols}, 1fr)`;
  els.sheetPreviewGrid.style.gridTemplateRows = `repeat(${layout.rows}, 1fr)`;
  const cells = layout.perPage;
  const sampleCount = Math.min(3, cells);
  els.sheetPreviewGrid.innerHTML = Array.from({ length: cells }, (_, i) =>
    `<div class="sheet-preview-cell${i < sampleCount ? " sample" : ""}" aria-hidden="true"></div>`
  ).join("");

  const labelMm = `${ptToMm(layout.lw).toFixed(1)} × ${ptToMm(layout.lh).toFixed(1)}`;
  const rowCount = state.rows.length;
  const pages = rowCount > 0 ? Math.ceil(rowCount / layout.perPage) : 0;
  els.sheetPreviewHint.textContent =
    `${layout.cols} colonne${layout.cols > 1 ? "s" : ""} × ${layout.rows} ligne${layout.rows > 1 ? "s" : ""} — étiquette ${labelMm} mm`;
  let stats = `${layout.perPage} étiquette${layout.perPage > 1 ? "s" : ""} par feuille ${fmtLabel}`;
  if (rowCount > 0) stats += ` · ${rowCount} ligne${rowCount > 1 ? "s" : ""} → ${pages} feuille${pages > 1 ? "s" : ""} PDF`;
  else stats += " · importez un CSV pour estimer le nombre de feuilles";
  els.sheetStats.textContent = stats;
}

function colorForColumn(name) {
  let h = 0;
  for (let i = 0; i < name.length; i++) h = (h * 31 + name.charCodeAt(i)) % 360;
  return `hsl(${h}, 70%, 45%)`;
}
function isBarcodeColumn(name) { return /ean|gencod|gencode|barcode|code.?barre|upc/i.test(name); }

function nextZoneType(type) {
  if (type === "text") return "barcode";
  if (type === "barcode") return "qrcode";
  return "text";
}

function zoneTypeButtonLabel(type) {
  if (type === "barcode") return "▮▮ EAN";
  if (type === "qrcode") return "QR";
  return "Aa";
}

function zoneTypeButtonClass(type) {
  if (type === "barcode") return "barcode";
  if (type === "qrcode") return "qrcode";
  return "";
}

function isCodeZoneType(type) {
  return type === "barcode" || type === "qrcode";
}

/* Polices disponibles (clé → police PDF standard + rendu CSS pour l'aperçu) */
const FONTS = {
  "Helvetica":       { label: "Helvetica",        std: "Helvetica",          css: "Arial, Helvetica, sans-serif",          weight: "normal", style: "normal" },
  "Helvetica-Bold":  { label: "Helvetica gras",   std: "HelveticaBold",      css: "Arial, Helvetica, sans-serif",          weight: "bold",   style: "normal" },
  "Helvetica-Italic":{ label: "Helvetica italique",std: "HelveticaOblique",  css: "Arial, Helvetica, sans-serif",          weight: "normal", style: "italic" },
  "Times":           { label: "Times",            std: "TimesRoman",         css: "'Times New Roman', Times, serif",       weight: "normal", style: "normal" },
  "Times-Bold":      { label: "Times gras",       std: "TimesRomanBold",     css: "'Times New Roman', Times, serif",       weight: "bold",   style: "normal" },
  "Times-Italic":    { label: "Times italique",   std: "TimesRomanItalic",   css: "'Times New Roman', Times, serif",       weight: "normal", style: "italic" },
  "Courier":         { label: "Courier",          std: "Courier",            css: "'Courier New', Courier, monospace",     weight: "normal", style: "normal" },
  "Courier-Bold":    { label: "Courier gras",     std: "CourierBold",        css: "'Courier New', Courier, monospace",     weight: "bold",   style: "normal" },
};
const DEFAULT_FONT = "Helvetica";

function isCustomFontKey(key) { return typeof key === "string" && key.startsWith("custom:"); }
function findCustomFont(key) { return state.customFonts.find((c) => "custom:" + c.id === key); }

function fontCss(key) {
  if (isCustomFontKey(key)) {
    const cf = findCustomFont(key);
    return cf ? { css: `'${cf.family}', sans-serif`, weight: "normal", style: "normal" } : FONTS[DEFAULT_FONT];
  }
  return FONTS[key] || FONTS[DEFAULT_FONT];
}

/* Options du menu de police : intégrées + personnalisées */
function buildFontOptions(selectedKey) {
  let html = '<optgroup label="Polices intégrées">';
  html += Object.entries(FONTS).map(([k, f]) => `<option value="${k}" ${selectedKey === k ? "selected" : ""}>${f.label}</option>`).join("");
  html += "</optgroup>";
  if (state.customFonts.length) {
    html += '<optgroup label="Mes polices">';
    html += state.customFonts.map((cf) => `<option value="custom:${cf.id}" ${selectedKey === "custom:" + cf.id ? "selected" : ""}>${escapeHtml(cf.name)}</option>`).join("");
    html += "</optgroup>";
  }
  return html;
}

/* Charge les polices perso depuis IndexedDB et les enregistre pour l'aperçu (FontFace) */
async function loadCustomFonts() {
  let list = [];
  try { list = await dbGetAllFonts(); } catch (e) { console.error(e); }
  state.customFonts = list.map((f) => ({ id: f.id, name: f.name, family: "cf_" + f.id, blob: f.blob }));
  for (const cf of state.customFonts) {
    try {
      if (![...document.fonts].some((ff) => ff.family === cf.family)) {
        const buf = await cf.blob.arrayBuffer();
        const face = new FontFace(cf.family, buf);
        await face.load();
        document.fonts.add(face);
      }
    } catch (e) { console.warn("FontFace load échouée", cf.name, e); }
  }
  renderCustomFontsList();
}

function renderCustomFontsList() {
  if (!state.customFonts.length) { els.customFontsList.innerHTML = ""; return; }
  els.customFontsList.innerHTML = state.customFonts.map((cf) =>
    `<span class="font-chip" style="font-family:'${cf.family}'" title="${escapeHtml(cf.name)}">${escapeHtml(cf.name)}<button class="font-del" data-del="${cf.id}" title="Supprimer la police">✕</button></span>`
  ).join("");
}

async function handleFontFile(file) {
  hideError();
  if (!file) return;
  if (!/\.(ttf|otf)$/i.test(file.name)) { showError("Police non prise en charge : choisissez un fichier .ttf ou .otf."); return; }
  try {
    await dbAddFont(file);
    await loadCustomFonts();
    renderColumnList(); // rafraîchir les menus de police
  } catch (e) {
    console.error(e);
    showError("Impossible d'importer la police : " + e.message);
  }
}

async function deleteCustomFont(id) {
  if (!confirm("Supprimer cette police ? Les colonnes qui l'utilisaient repasseront en Helvetica.")) return;
  await dbDeleteFont(id);
  await loadCustomFonts();
  renderColumnList();
  renderZones();
}

/* Valeur d'exemple (1re ligne non vide) pour l'aperçu d'une colonne */
function sampleValue(col) {
  for (const row of state.rows) {
    const v = (row[col] ?? "").toString().trim();
    if (v) return v;
  }
  return col;
}

/* ---------- Groupes de colonnes ---------- */
function isGroupKey(k) { return typeof k === "string" && k.startsWith("group:"); }
function groupKey(g) { return "group:" + g.id; }
function getGroupById(id) { return state.groups.find((g) => g.id === id); }
function getGroup(key) { return isGroupKey(key) ? getGroupById(key.slice(6)) : null; }
function groupLabel(g) {
  if (g.name && g.name.trim()) return g.name.trim();
  return g.cols.join(" + ");
}

/* Liste de tous les éléments plaçables : colonnes brutes + groupes */
function placeableItems() {
  const items = state.headers.map((h) => ({ key: h, label: h, isGroup: false }));
  for (const g of state.groups) items.push({ key: groupKey(g), label: groupLabel(g), isGroup: true });
  return items;
}

/* Valeur d'une clé (colonne ou groupe) pour une ligne donnée */
function genValue(row, key) {
  const g = getGroup(key);
  if (g) {
    const vals = g.cols.map((c) => (row[c] ?? "").toString().trim()).filter((v) => v !== "");
    return vals.join(g.sep);
  }
  return (row[key] ?? "").toString().trim();
}

/* Valeur d'aperçu (1re ligne) pour une colonne ou un groupe */
function previewValue(key) {
  const g = getGroup(key);
  if (g) {
    const row = state.rows[0] || {};
    const vals = g.cols.map((c) => (row[c] ?? "").toString().trim()).filter((v) => v !== "");
    return vals.length ? vals.join(g.sep) : groupLabel(g);
  }
  return sampleValue(key);
}

async function renderCalPdf(tpl) {
  els.calLoading.hidden = false;
  els.calStage.style.visibility = "hidden";
  try {
    const data = await tpl.blob.arrayBuffer();
    const pdf = await pdfjsLib.getDocument({ data }).promise;
    const page = await pdf.getPage(1);

    const wrapWidth = els.calStage.parentElement.clientWidth - 32;
    const base = page.getViewport({ scale: 1 });
    state.cal.labelWPt = base.width;
    state.cal.labelHPt = base.height;
    const scale = Math.min(2, Math.max(0.4, (wrapWidth > 0 ? wrapWidth : 800) / base.width));
    const viewport = page.getViewport({ scale });

    const canvas = els.calCanvas;
    const ctx = canvas.getContext("2d");
    const dpr = window.devicePixelRatio || 1;
    canvas.width = Math.round(viewport.width * dpr);
    canvas.height = Math.round(viewport.height * dpr);
    canvas.style.width = viewport.width + "px";
    canvas.style.height = viewport.height + "px";
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    await page.render({ canvasContext: ctx, viewport }).promise;

    state.cal.pageW = viewport.width;
    state.cal.pageH = viewport.height;
    state.cal.scale = scale;
    els.calStage.style.width = viewport.width + "px";
    els.calStage.style.height = viewport.height + "px";
    els.calStage.style.visibility = "visible";
  } catch (err) {
    console.error(err);
    showError("Impossible d'afficher ce PDF : " + err.message);
  } finally {
    els.calLoading.hidden = true;
  }
}

function renderColumnList() {
  if (state.headers.length === 0) {
    els.calColumnList.innerHTML = `<li class="cal-empty-cols">Importez un CSV ou JSON (étape 1) pour voir les colonnes à placer.</li>`;
    return;
  }
  els.calColumnList.innerHTML = placeableItems().map((it) => {
    const h = it.key;
    const zone = state.cal.zones.find((z) => z.col === h);
    const placed = !!zone;
    const selected = state.cal.selectedColumn === h ? " selected" : "";
    const color = colorForColumn(h);
    const typeClass = placed ? zoneTypeButtonClass(zone.type) : "";
    const typeBtn = (placed && !it.isGroup)
      ? `<button class="cal-col-type${typeClass ? ` ${typeClass}` : ""}" data-type="${escapeHtml(h)}" title="Basculer : texte / EAN / QR code">${zoneTypeButtonLabel(placed ? zone.type : "text")}</button>`
      : "";
    const groupTag = it.isGroup ? `<span class="cal-col-tag">groupe</span>` : "";
    const editBtn = it.isGroup ? `<button class="cal-col-edit" data-edit="${escapeHtml(h)}" title="Modifier le groupe">✎</button>` : "";
    let opts = "";
    if (placed && zone.type === "text") {
      const fontOptions = buildFontOptions(zone.font);
      opts = `
        <div class="cal-col-opts">
          <select class="cal-font" data-col="${escapeHtml(h)}" title="Police">${fontOptions}</select>
          <input class="cal-size" data-col="${escapeHtml(h)}" type="number" min="4" max="200" step="0.5"
                 placeholder="auto" value="${zone.size != null ? zone.size : ""}" title="Taille en points (vide = auto)" />
          <span class="cal-size-unit">pt</span>
        </div>`;
    }
    return `
      <li class="cal-col-item${selected}" data-col="${escapeHtml(h)}">
        <div class="cal-col-main">
          <span class="cal-col-dot" style="background:${color}"></span>
          <span class="cal-col-name">${escapeHtml(it.label)}</span>
          ${groupTag}
          ${editBtn}
          ${typeBtn}
          <span class="cal-col-state ${placed ? "placed" : ""}" title="${placed ? "Zone placée" : "Non placée"}">${placed ? "✓" : "○"}</span>
          ${placed ? `<button class="cal-col-del" data-del="${escapeHtml(h)}" title="Retirer la zone">✕</button>` : ""}
        </div>
        ${opts}
      </li>`;
  }).join("");
}

function renderZones() {
  els.calOverlay.innerHTML = "";
  els.calOverlay.classList.toggle("no-col", !state.cal.selectedColumn);
  state.cal.zones.forEach((z) => {
    const isBc = z.type === "barcode";
    const isQr = z.type === "qrcode";
    const color = isCodeZoneType(z.type) ? (isQr ? "#1d4ed8" : "#0f172a") : colorForColumn(z.col);
    const g = getGroup(z.col);
    const label = g ? groupLabel(g) : z.col;
    const el = document.createElement("div");
    el.className = "cal-zone"
      + (isBc ? " barcode" : "")
      + (isQr ? " qrcode" : "");
    el.dataset.col = z.col;
    el.style.left = (z.x * 100) + "%";
    el.style.top = (z.y * 100) + "%";
    el.style.width = (z.w * 100) + "%";
    el.style.height = (z.h * 100) + "%";
    el.style.borderColor = color;
    if (isCodeZoneType(z.type)) {
      el.style.background = isQr ? "rgba(29, 78, 216, 0.12)" : "rgba(15, 23, 42, 0.12)";
    } else {
      el.style.background = color.replace("hsl", "hsla").replace(")", ", 0.12)");
    }
    el.title = label;

    let inner;
    if (isBc) {
      inner = `<span class="zone-label bc" style="background:${color}">▮▮ ${escapeHtml(label)}</span>`;
    } else if (isQr) {
      inner = `<span class="zone-label qr" style="background:${color}">QR ${escapeHtml(label)}</span>`;
    } else {
      // Aperçu du texte avec la police et la taille choisies
      const f = fontCss(z.font);
      const scale = state.cal.scale || 1;
      const zoneHpx = z.h * state.cal.pageH;
      const pxSize = z.size != null ? z.size * scale : Math.min(zoneHpx * 0.72, 16 * scale);
      const preview = escapeHtml(previewValue(z.col));
      inner = `
        <span class="zone-name" style="background:${color}">${escapeHtml(label)}</span>
        <span class="zone-preview" style="font-family:${f.css};font-weight:${f.weight};font-style:${f.style};font-size:${pxSize}px">${preview}</span>`;
    }
    el.innerHTML = inner +
      `<button class="zone-del" title="Supprimer">✕</button>
       <span class="zone-handle" style="border-color:${color}"></span>`;
    els.calOverlay.appendChild(el);
  });
}

function updateCalStatus() {
  if (state.headers.length === 0) { els.calStatus.textContent = "CSV requis"; return; }
  const placed = state.cal.zones.length;
  const total = placeableItems().length;
  els.calStatus.textContent = `${placed}/${total} zone${total > 1 ? "s" : ""} placée${placed > 1 ? "s" : ""}`;
  renderSheetPreview();
}

/* -------- Dessin / déplacement / redimensionnement -------- */
let drag = null;
function overlayPoint(e) {
  const r = els.calOverlay.getBoundingClientRect();
  return { x: clamp((e.clientX - r.left) / r.width, 0, 1), y: clamp((e.clientY - r.top) / r.height, 0, 1) };
}
function clamp(v, min, max) { return Math.max(min, Math.min(max, v)); }

els.calOverlay.addEventListener("pointerdown", (e) => {
  const zoneEl = e.target.closest(".cal-zone");
  if (e.target.classList.contains("zone-del")) {
    const col = zoneEl.dataset.col;
    state.cal.zones = state.cal.zones.filter((z) => z.col !== col);
    renderZones(); renderColumnList(); updateCalStatus();
    return;
  }
  const p = overlayPoint(e);
  if (e.target.classList.contains("zone-handle")) {
    const col = zoneEl.dataset.col;
    const z = state.cal.zones.find((z) => z.col === col);
    drag = { mode: "resize", col, startX: p.x, startY: p.y, orig: { ...z } };
    els.calOverlay.setPointerCapture(e.pointerId); return;
  }
  if (zoneEl) {
    const col = zoneEl.dataset.col;
    const z = state.cal.zones.find((z) => z.col === col);
    drag = { mode: "move", col, startX: p.x, startY: p.y, orig: { ...z } };
    els.calOverlay.setPointerCapture(e.pointerId); return;
  }
  if (!state.cal.selectedColumn) { showError("Sélectionnez d'abord une colonne dans la liste de gauche."); return; }
  hideError();
  drag = { mode: "create", col: state.cal.selectedColumn, startX: p.x, startY: p.y };
  const ex = state.cal.zones.find((z) => z.col === drag.col);
  if (ex) { ex.x = p.x; ex.y = p.y; ex.w = 0; ex.h = 0; }
  else state.cal.zones.push({ col: drag.col, x: p.x, y: p.y, w: 0, h: 0, type: isBarcodeColumn(drag.col) ? "barcode" : "text", font: DEFAULT_FONT, size: null });
  renderZones();
  els.calOverlay.setPointerCapture(e.pointerId);
});
els.calOverlay.addEventListener("pointermove", (e) => {
  if (!drag) return;
  const p = overlayPoint(e);
  const z = state.cal.zones.find((z) => z.col === drag.col);
  if (!z) return;
  if (drag.mode === "create") {
    z.x = Math.min(drag.startX, p.x); z.y = Math.min(drag.startY, p.y);
    z.w = Math.abs(p.x - drag.startX); z.h = Math.abs(p.y - drag.startY);
  } else if (drag.mode === "move") {
    z.x = clamp(drag.orig.x + (p.x - drag.startX), 0, 1 - z.w);
    z.y = clamp(drag.orig.y + (p.y - drag.startY), 0, 1 - z.h);
  } else if (drag.mode === "resize") {
    z.w = clamp(drag.orig.w + (p.x - drag.startX), 0.01, 1 - z.x);
    z.h = clamp(drag.orig.h + (p.y - drag.startY), 0.01, 1 - z.y);
  }
  renderZones();
});
els.calOverlay.addEventListener("pointerup", (e) => {
  if (!drag) return;
  const z = state.cal.zones.find((z) => z.col === drag.col);
  if (drag.mode === "create" && z && (z.w < 0.01 || z.h < 0.01)) state.cal.zones = state.cal.zones.filter((x) => x.col !== drag.col);
  drag = null;
  renderZones(); renderColumnList(); updateCalStatus();
  try { els.calOverlay.releasePointerCapture(e.pointerId); } catch (_) {}
});

els.calColumnList.addEventListener("click", (e) => {
  const delBtn = e.target.closest(".cal-col-del");
  if (delBtn) {
    const col = delBtn.dataset.del;
    state.cal.zones = state.cal.zones.filter((z) => z.col !== col);
    renderZones(); renderColumnList(); updateCalStatus(); return;
  }
  const editBtn = e.target.closest(".cal-col-edit");
  if (editBtn) {
    const g = getGroup(editBtn.dataset.edit);
    if (g) openGroupModal(g.id);
    return;
  }
  const typeBtn = e.target.closest(".cal-col-type");
  if (typeBtn) {
    const z = state.cal.zones.find((z) => z.col === typeBtn.dataset.type);
    if (z) { z.type = nextZoneType(z.type); renderZones(); renderColumnList(); }
    return;
  }
  if (e.target.closest(".cal-col-opts")) return; // clics sur police/taille : pas de sélection
  const item = e.target.closest(".cal-col-item");
  if (!item || !item.dataset.col) return;
  const col = item.dataset.col;
  state.cal.selectedColumn = state.cal.selectedColumn === col ? null : col;
  renderColumnList();
  els.calOverlay.classList.toggle("no-col", !state.cal.selectedColumn);
});

// Police par colonne
els.calColumnList.addEventListener("change", (e) => {
  const sel = e.target.closest(".cal-font");
  if (!sel) return;
  const z = state.cal.zones.find((z) => z.col === sel.dataset.col);
  if (z) { z.font = sel.value; renderZones(); }
});
// Taille par colonne (vide = auto)
els.calColumnList.addEventListener("input", (e) => {
  const inp = e.target.closest(".cal-size");
  if (!inp) return;
  const z = state.cal.zones.find((z) => z.col === inp.dataset.col);
  if (!z) return;
  const v = parseFloat(inp.value);
  z.size = (inp.value !== "" && v > 0) ? v : null;
  renderZones();
});

/* -------- Modale : groupes de colonnes -------- */
function openGroupModal(id) {
  if (state.headers.length === 0) { showError("Importez d'abord un CSV pour créer un groupe."); return; }
  const existing = id ? getGroupById(id) : null;
  groupDraft = existing
    ? { id: existing.id, name: existing.name || "", sep: existing.sep, cols: existing.cols.slice() }
    : { id: null, name: "", sep: " x ", cols: [] };
  els.groupModalTitle.textContent = existing ? "Modifier le groupe de colonnes" : "Nouveau groupe de colonnes";
  els.grpName.value = groupDraft.name;
  els.grpSep.value = groupDraft.sep;
  els.grpDeleteBtn.hidden = !existing;
  renderGroupCols();
  updateGroupPreview();
  els.groupModal.hidden = false;
}
function closeGroupModal() { els.groupModal.hidden = true; groupDraft = null; }

function renderGroupCols() {
  els.grpCols.innerHTML = state.headers.map((h) => {
    const idx = groupDraft.cols.indexOf(h);
    const sel = idx >= 0;
    return `<button type="button" class="grp-col-chip ${sel ? "sel" : ""}" data-col="${escapeHtml(h)}">${sel ? `<span class="grp-ord">${idx + 1}</span>` : ""}${escapeHtml(h)}</button>`;
  }).join("");
}
function updateGroupPreview() {
  const row = state.rows[0] || {};
  const vals = groupDraft.cols.map((c) => (row[c] ?? "").toString().trim()).filter((v) => v !== "");
  els.grpPreview.textContent = vals.length ? vals.join(groupDraft.sep) : "(sélectionnez des colonnes)";
}

els.createGroupBtn.addEventListener("click", () => openGroupModal(null));
els.groupModal.addEventListener("click", (e) => { if (e.target.closest("[data-gclose]")) closeGroupModal(); });
els.grpName.addEventListener("input", (e) => { groupDraft.name = e.target.value; });
els.grpSep.addEventListener("input", (e) => { groupDraft.sep = e.target.value; updateGroupPreview(); });
els.grpPresets.addEventListener("click", (e) => {
  const b = e.target.closest("button[data-sep]");
  if (!b) return;
  groupDraft.sep = b.dataset.sep;
  els.grpSep.value = b.dataset.sep;
  updateGroupPreview();
});
els.grpCols.addEventListener("click", (e) => {
  const chip = e.target.closest(".grp-col-chip");
  if (!chip) return;
  const col = chip.dataset.col;
  const i = groupDraft.cols.indexOf(col);
  if (i >= 0) groupDraft.cols.splice(i, 1);
  else groupDraft.cols.push(col);
  renderGroupCols();
  updateGroupPreview();
});
els.grpSaveBtn.addEventListener("click", () => {
  if (groupDraft.cols.length < 1) { showError("Sélectionnez au moins une colonne pour le groupe."); return; }
  hideError();
  if (groupDraft.id) {
    const g = getGroupById(groupDraft.id);
    if (g) { g.name = groupDraft.name.trim(); g.sep = groupDraft.sep; g.cols = groupDraft.cols.slice(); }
  } else {
    const id = "g" + Date.now().toString(36) + Math.random().toString(36).slice(2, 6);
    state.groups.push({ id, name: groupDraft.name.trim(), sep: groupDraft.sep, cols: groupDraft.cols.slice() });
  }
  closeGroupModal();
  renderColumnList();
  renderZones();
  updateCalStatus();
});
els.grpDeleteBtn.addEventListener("click", () => {
  if (!groupDraft || !groupDraft.id) return;
  if (!confirm("Supprimer ce groupe ? La zone associée sera retirée.")) return;
  const key = "group:" + groupDraft.id;
  state.groups = state.groups.filter((g) => g.id !== groupDraft.id);
  state.cal.zones = state.cal.zones.filter((z) => z.col !== key);
  if (state.cal.selectedColumn === key) state.cal.selectedColumn = null;
  closeGroupModal();
  renderColumnList();
  renderZones();
  updateCalStatus();
});

els.calClearBtn.addEventListener("click", () => {
  if (state.cal.zones.length === 0) return;
  if (!confirm("Effacer toutes les zones de ce modèle ?")) return;
  state.cal.zones = [];
  renderZones(); renderColumnList(); updateCalStatus();
});
els.calSaveBtn.addEventListener("click", async () => {
  if (!state.cal.templateId) { showError("Choisissez d'abord un modèle."); return; }
  const tpl = await dbGet(state.cal.templateId);
  if (!tpl) { showError("Modèle introuvable."); return; }
  readSheetSettingsFromUi();
  tpl.calibration = {
    zones: state.cal.zones.map((z) => ({ col: z.col, x: round(z.x), y: round(z.y), w: round(z.w), h: round(z.h), type: z.type || "text", font: z.font || DEFAULT_FONT, size: z.size != null ? z.size : null })),
    groups: state.groups.map((g) => ({ id: g.id, name: g.name || "", sep: g.sep, cols: g.cols.slice() })),
    sheet: { format: state.sheet.format, orientation: state.sheet.orientation, marginMm: state.sheet.marginMm, gapMm: state.sheet.gapMm },
    updatedAt: new Date().toISOString(), columns: state.headers.slice(),
  };
  await dbPut(tpl);
  state.templates = state.templates.map((item) => item.id === tpl.id ? { ...item, calibration: tpl.calibration } : item);
  if (state.expandedProjectId === String(state.currentProject?.id)) {
    const project = state.cachedProjects.find((p) => String(p.id) === state.expandedProjectId);
    if (project) updateProjectExpandPanel(project);
  }
  els.calSaveBtn.textContent = "✓ Enregistré";
  setTimeout(() => (els.calSaveBtn.textContent = "💾 Enregistrer"), 1600);
});
function round(n) { return Math.round(n * 10000) / 10000; }

let labelPreviewBlobUrl = null;

function closeLabelPreviewModal() {
  if (els.labelPreviewModal) els.labelPreviewModal.hidden = true;
  if (labelPreviewBlobUrl) {
    URL.revokeObjectURL(labelPreviewBlobUrl);
    labelPreviewBlobUrl = null;
  }
  if (els.labelPreviewFrame) els.labelPreviewFrame.removeAttribute("src");
}

async function buildPreviewLabelPdf(maxLabels = 3) {
  const tpl = await dbGet(state.cal.templateId);
  if (!tpl) throw new Error("Modèle introuvable.");
  const ctx = await createLabelPdfContext(tpl);
  const rows = state.rows.slice(0, Math.max(1, Math.min(maxLabels, state.rows.length)));
  for (let i = 0; i < rows.length; i++) {
    const page = ctx.outDoc.addPage([ctx.lw, ctx.lh]);
    await drawLabelOnPage(page, rows[i], 0, 0, ctx.lw, ctx.lh, ctx);
  }
  return ctx.outDoc.save();
}

async function openLabelPreviewModal() {
  hideError();
  if (!validateLabelExport()) return;
  if (els.labelPreviewModal) els.labelPreviewModal.hidden = false;
  if (els.labelPreviewStatus) {
    els.labelPreviewStatus.hidden = false;
    els.labelPreviewStatus.textContent = "Génération de l'aperçu…";
  }
  if (els.labelPreviewFrame) els.labelPreviewFrame.hidden = true;
  const previewCount = Math.min(3, state.rows.length);
  if (els.labelPreviewSubtitle) {
    els.labelPreviewSubtitle.textContent =
      `${previewCount} étiquette${previewCount > 1 ? "s" : ""} (sur ${state.rows.length}) — vérifiez texte et codes-barres avant l'export complet.`;
  }
  try {
    const bytes = await buildPreviewLabelPdf(3);
    if (labelPreviewBlobUrl) URL.revokeObjectURL(labelPreviewBlobUrl);
    labelPreviewBlobUrl = URL.createObjectURL(new Blob([bytes], { type: "application/pdf" }));
    if (els.labelPreviewFrame) {
      els.labelPreviewFrame.src = labelPreviewBlobUrl;
      els.labelPreviewFrame.hidden = false;
    }
    if (els.labelPreviewStatus) els.labelPreviewStatus.hidden = true;
  } catch (err) {
    if (els.labelPreviewStatus) {
      els.labelPreviewStatus.hidden = false;
      els.labelPreviewStatus.textContent = "Erreur : " + err.message;
    }
  }
}

if (els.calPreviewBtn) els.calPreviewBtn.addEventListener("click", openLabelPreviewModal);
if (els.labelPreviewModal) {
  els.labelPreviewModal.addEventListener("click", (e) => {
    if (e.target.closest("[data-preview-close]")) closeLabelPreviewModal();
  });
}
if (els.labelPreviewExportBtn) {
  els.labelPreviewExportBtn.addEventListener("click", async () => {
    closeLabelPreviewModal();
    await generateLabelsPdf();
  });
}

els.calExportBtn.addEventListener("click", generateLabelsPdf);
if (els.sheetFormat) {
  const onSheetUiChange = () => renderSheetPreview();
  els.sheetFormat.addEventListener("change", onSheetUiChange);
  els.sheetOrientation.addEventListener("change", onSheetUiChange);
  els.sheetMargin.addEventListener("input", onSheetUiChange);
  els.sheetGap.addEventListener("input", onSheetUiChange);
  els.sheetExportBtn.addEventListener("click", generateSheetPdf);
}

/* ============================================================================
 *  GÉNÉRATION DU PDF D'ÉTIQUETTES
 * ========================================================================== */
function showGen(msg) { els.genText.textContent = msg; els.genOverlay.hidden = false; }
function hideGen() { els.genOverlay.hidden = true; }
function tick() { return new Promise((r) => setTimeout(r, 0)); }

function tryBarcode(canvas, value, format, opts) {
  let ok = true;
  try { JsBarcode(canvas, value, { format, valid: (v) => (ok = v), ...opts }); }
  catch (e) { ok = false; }
  return ok;
}
async function makeBarcodePng(outDoc, value) {
  const digits = String(value).replace(/\D/g, "");
  const opts = { displayValue: true, margin: 4, fontSize: 20, height: 90, width: 2 };
  let canvas = document.createElement("canvas");
  let ok = false;
  if (/^\d{12,13}$/.test(digits)) ok = tryBarcode(canvas, digits, "EAN13", opts);
  if (!ok) { canvas = document.createElement("canvas"); ok = tryBarcode(canvas, String(value) || digits, "CODE128", opts); }
  if (!ok) return null;
  try { return await outDoc.embedPng(canvas.toDataURL("image/png")); }
  catch (e) { console.warn("embedPng failed", e); return null; }
}

async function makeQrCodePng(outDoc, value) {
  if (!window.QRious) return null;
  const text = String(value ?? "").trim();
  if (!text) return null;
  try {
    const qr = new QRious({
      value: text,
      size: 256,
      level: "M",
      background: "white",
      foreground: "black",
    });
    return await outDoc.embedPng(qr.toDataURL("image/png"));
  } catch (e) {
    console.warn("QR code failed", e);
    return null;
  }
}
function drawFittedText(page, font, text, xPt, zoneBottom, wPt, hPt, fixedSize) {
  const { rgb } = PDFLib;
  const pad = Math.min(2, wPt * 0.05);
  let size;
  if (fixedSize && fixedSize > 0) {
    size = fixedSize; // taille imposée par l'utilisateur : respectée telle quelle
  } else {
    size = Math.min(hPt * 0.72, 16);
    if (size < 4) size = 4;
    while (size > 4 && font.widthOfTextAtSize(text, size) > (wPt - 2 * pad)) size -= 0.5;
  }
  const y = zoneBottom + (hPt - size) / 2 + size * 0.18;
  page.drawText(text, { x: xPt + pad, y, size, font, color: rgb(0, 0, 0) });
}
function downloadBytes(bytes, filename) {
  const blob = new Blob([bytes], { type: "application/pdf" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url; a.download = filename; a.click();
  setTimeout(() => URL.revokeObjectURL(url), 1000);
}

async function createLabelPdfContext(tpl) {
  const { PDFDocument, StandardFonts } = PDFLib;
  const templateBytes = await tpl.blob.arrayBuffer();
  const templateDoc = await PDFDocument.load(templateBytes, { ignoreEncryption: true });
  const outDoc = await PDFDocument.create();
  if (window.fontkit) { try { outDoc.registerFontkit(window.fontkit); } catch (e) {} }
  const embeddedPages = await outDoc.embedPdf(templateDoc, [0]);
  const embeddedPage = embeddedPages[0];
  const { width: lw, height: lh } = templateDoc.getPage(0).getSize();
  state.cal.labelWPt = lw;
  state.cal.labelHPt = lh;
  const fontCache = {};
  async function getFont(key) {
    if (fontCache[key]) return fontCache[key];
    let font = null;
    if (isCustomFontKey(key)) {
      const cf = findCustomFont(key);
      if (cf && window.fontkit) {
        try {
          const bytes = await cf.blob.arrayBuffer();
          font = await outDoc.embedFont(bytes, { subset: true });
        } catch (e) { console.warn("Embarquement police perso échoué, repli Helvetica", e); }
      }
    }
    if (!font) {
      const meta = FONTS[key] || FONTS[DEFAULT_FONT];
      font = await outDoc.embedFont(StandardFonts[meta.std]);
    }
    fontCache[key] = font;
    return font;
  }
  return { outDoc, templateDoc, embeddedPage, lw, lh, getFont };
}

async function drawLabelOnPage(page, row, ox, oy, lw, lh, ctx) {
  page.drawPage(ctx.embeddedPage, { x: ox, y: oy, width: lw, height: lh });
  for (const z of state.cal.zones) {
    const value = genValue(row, z.col);
    if (!value) continue;
    const xPt = ox + z.x * lw;
    const wPt = z.w * lw;
    const hPt = z.h * lh;
    const zoneBottom = oy + lh - (z.y + z.h) * lh;
    if (z.type === "barcode" || z.type === "qrcode") {
      const png = z.type === "qrcode"
        ? await makeQrCodePng(ctx.outDoc, value)
        : await makeBarcodePng(ctx.outDoc, value);
      if (png) {
        const nat = png.scale(1);
        const sc = Math.min(wPt / nat.width, hPt / nat.height);
        const dw = nat.width * sc;
        const dh = nat.height * sc;
        page.drawImage(png, {
          x: xPt + (wPt - dw) / 2,
          y: zoneBottom + (hPt - dh) / 2,
          width: dw,
          height: dh,
        });
      } else {
        const font = await ctx.getFont(z.font);
        drawFittedText(page, font, value, xPt, zoneBottom, wPt, hPt, z.size);
      }
    } else {
      const font = await ctx.getFont(z.font);
      drawFittedText(page, font, value, xPt, zoneBottom, wPt, hPt, z.size);
    }
  }
}

function validateLabelExport() {
  if (state.headers.length === 0) { showError("Importez d'abord un fichier CSV ou JSON (étape 1)."); return false; }
  if (state.rows.length === 0) { showError("Le CSV ne contient aucune ligne de données."); return false; }
  if (!state.cal.templateId) { showError("Choisissez d'abord un modèle (étape 2)."); return false; }
  if (state.cal.zones.length === 0) { showError("Placez au moins une colonne sur le modèle (étape 3)."); return false; }
  return true;
}

async function generateLabelsPdf() {
  hideError();
  if (!validateLabelExport()) return;
  const tpl = await dbGet(state.cal.templateId);
  if (!tpl) { showError("Modèle introuvable."); return; }

  showGen("Préparation…");
  await tick();
  try {
    const ctx = await createLabelPdfContext(tpl);
    const rows = state.rows;
    for (let i = 0; i < rows.length; i++) {
      if (i % 3 === 0) { showGen(`Étiquette ${i + 1} / ${rows.length}…`); await tick(); }
      const page = ctx.outDoc.addPage([ctx.lw, ctx.lh]);
      await drawLabelOnPage(page, rows[i], 0, 0, ctx.lw, ctx.lh, ctx);
    }
    showGen("Finalisation du PDF…");
    await tick();
    const bytes = await ctx.outDoc.save();
    downloadBytes(bytes, (tpl.name.replace(/\.pdf$/i, "") || "etiquettes") + "_etiquettes.pdf");
    renderSheetPreview();
  } catch (err) {
    console.error(err);
    showError("Erreur pendant la génération : " + err.message);
  } finally {
    hideGen();
  }
}

async function generateSheetPdf() {
  hideError();
  if (!validateLabelExport()) return;
  readSheetSettingsFromUi();
  const layout = computeSheetLayout();
  if (layout.error) { showError(layout.error); return; }

  const tpl = await dbGet(state.cal.templateId);
  if (!tpl) { showError("Modèle introuvable."); return; }

  const fmtLabel = layout.fmt.label;
  showGen("Préparation…");
  await tick();
  try {
    const ctx = await createLabelPdfContext(tpl);
    const rows = state.rows;
    const { perPage, positions, sheetW, sheetH, lw, lh } = layout;
    let rowIdx = 0;
    let pageNum = 0;
    const totalPages = Math.ceil(rows.length / perPage) || 1;

    while (rowIdx < rows.length) {
      if (pageNum % 2 === 0) {
        showGen(`Feuille ${pageNum + 1} / ${totalPages} (${fmtLabel})…`);
        await tick();
      }
      const page = ctx.outDoc.addPage([sheetW, sheetH]);
      for (let slot = 0; slot < perPage && rowIdx < rows.length; slot++) {
        const pos = positions[slot];
        await drawLabelOnPage(page, rows[rowIdx], pos.x, pos.y, lw, lh, ctx);
        rowIdx++;
      }
      pageNum++;
    }

    showGen("Finalisation du PDF…");
    await tick();
    const bytes = await ctx.outDoc.save();
    const base = (tpl.name.replace(/\.pdf$/i, "") || "etiquettes");
    downloadBytes(bytes, `${base}_${fmtLabel}_planche.pdf`);
  } catch (err) {
    console.error(err);
    showError("Erreur pendant la génération : " + err.message);
  } finally {
    hideGen();
  }
}

/* ============================================================================
 *  APERÇU DES DONNÉES
 * ========================================================================== */
function getFilteredRows() {
  const q = state.query.trim().toLowerCase();
  if (!q) return state.rows;
  return state.rows.filter((row) => state.headers.some((h) => String(row[h]).toLowerCase().includes(q)));
}
function renderTable() {
  const rows = getFilteredRows();
  const thead = els.table.querySelector("thead");
  const tbody = els.table.querySelector("tbody");
  thead.innerHTML = "<tr><th class='idx-col'>#</th>" + state.headers.map((h) => `<th>${escapeHtml(h)}</th>`).join("") + "</tr>";
  const total = state.rows.length, shown = rows.length, cols = state.headers.length;
  let label = `${total} ligne${total > 1 ? "s" : ""} · ${cols} colonne${cols > 1 ? "s" : ""}`;
  if (shown !== total) label = `${shown} / ${label}`;
  els.rowCount.textContent = label;
  if (rows.length === 0) {
    tbody.innerHTML = `<tr><td colspan="${state.headers.length + 1}" class="empty-state">Aucun résultat.</td></tr>`;
    return;
  }
  tbody.innerHTML = rows.map((row, i) => {
    const cells = state.headers.map((h) => `<td>${escapeHtml(row[h])}</td>`).join("");
    return `<tr><td class="idx-col">${i + 1}</td>${cells}</tr>`;
  }).join("");
}
function exportCSV() {
  const rows = getFilteredRows();
  if (rows.length === 0) { showError("Rien à exporter."); return; }
  const esc = (v) => { const s = String(v ?? ""); return /[",\n;]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s; };
  const lines = [state.headers.map(esc).join(","), ...rows.map((r) => state.headers.map((h) => esc(r[h])).join(","))];
  const blob = new Blob(["\ufeff" + lines.join("\r\n")], { type: "text/csv;charset=utf-8" });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url; a.download = (state.fileName.replace(/\.csv$/i, "") || "export") + "_export.csv"; a.click();
  URL.revokeObjectURL(url);
}

/* ============================================================================
 *  UTILITAIRES
 * ========================================================================== */
function formatDate(value) {
  const date = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit", year: "numeric" });
}
function applyTheme(theme) {
  const safeTheme = theme === "dark" ? "dark" : "light";
  document.documentElement.dataset.theme = safeTheme;
  els.themeToggle.textContent = safeTheme === "dark" ? "Mode clair" : "Mode sombre";
  els.themeToggle.setAttribute("aria-label", safeTheme === "dark" ? "Activer le mode clair" : "Activer le mode sombre");
  localStorage.setItem("etiquettes-theme", safeTheme);
}
function showError(msg) { els.errorBox.textContent = msg; els.errorBox.hidden = false; }
function hideError() { els.errorBox.hidden = true; els.errorBox.textContent = ""; }

/* ============================================================================
 *  DISCUSSION PAR MODÈLE (projet partagé, 2+ membres)
 * ========================================================================== */
function canUseTemplateChat() {
  return !!(
    state.currentProject &&
    state.cal.templateId &&
    state.sharingEnabled &&
    state.templateChatEnabled &&
    state.templateChatTableReady
  );
}

function updateChatPanelTitle() {
  const tpl = state.templates.find((t) => t.id === state.cal.templateId);
  const label = tpl ? tpl.name : "modèle";
  if (els.chatPanelTitle) els.chatPanelTitle.textContent = `Discussion — ${label}`;
}

function updateChatUi() {
  const canChat = canUseTemplateChat();
  const inEditor = !!(state.currentProject && state.cal.templateId);
  const needsMigration = inEditor && state.sharingEnabled && state.templateChatEnabled && !state.templateChatTableReady;

  if (els.chatRailBtn) {
    els.chatRailBtn.hidden = !canChat;
    els.chatRailBtn.title = canChat ? "Discussion du modèle" : "";
  }
  document.querySelectorAll(".open-chat-btn").forEach((btn) => { btn.hidden = !canChat; });

  if (els.chatSetupNotice) els.chatSetupNotice.hidden = !needsMigration;
  if (els.chatPanelContent) els.chatPanelContent.hidden = needsMigration;
  if (els.chatTemplateHint && canChat) {
    els.chatTemplateHint.textContent =
      `Discussion partagée (${state.projectMemberCount} membres) — chaque modèle a son propre fil.`;
  }

  if (!canChat && !needsMigration && state.chat.open) closeChatPanel();
}

function openChatPanel() {
  if (!canUseTemplateChat() || !els.chatPanel) return;
  closeAccountPanel();
  updateChatPanelTitle();
  els.chatPanel.hidden = false;
  document.body.classList.add("chat-panel-open");
  state.chat.open = true;
  if (els.chatRailBtn) els.chatRailBtn.setAttribute("aria-expanded", "true");
  refreshTemplateChatMessages();
  startChatPolling();
  els.chatMessageInput?.focus();
}

function closeChatPanel() {
  document.body.classList.remove("chat-panel-open");
  state.chat.open = false;
  if (els.chatPanel) els.chatPanel.hidden = true;
  if (els.chatRailBtn) els.chatRailBtn.setAttribute("aria-expanded", "false");
  if (els.chatMessageInput) els.chatMessageInput.value = "";
  stopChatPolling();
}

function toggleChatPanel() {
  if (state.chat.open) closeChatPanel();
  else openChatPanel();
}

function renderTemplateChatMessages(messages) {
  if (!els.chatMessages) return;
  if (!messages.length) {
    els.chatMessages.innerHTML = `<p class="chat-hint">Envoyez le premier message sur ce modèle.</p>`;
    return;
  }
  els.chatMessages.innerHTML = messages.map((m) => {
    const cls = m.mine ? "mine" : "theirs";
    const time = formatChatTime(m.created_at);
    const delBtn = m.mine
      ? `<button type="button" class="chat-msg-del" data-delete-msg="${m.id}" title="Supprimer ce message">×</button>`
      : "";
    const author = !m.mine
      ? `<span class="chat-msg-author">${escapeHtml(m.sender_username || "?")}</span>`
      : "";
    return `<div class="chat-msg ${cls}" data-msg-id="${m.id}">${delBtn}${author}<span class="chat-msg-body">${escapeHtml(m.body)}</span><time>${escapeHtml(time)}</time></div>`;
  }).join("");
  els.chatMessages.scrollTop = els.chatMessages.scrollHeight;
}

function formatChatTime(value) {
  const d = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(d.getTime())) return "";
  const now = new Date();
  const sameDay = d.toDateString() === now.toDateString();
  if (sameDay) return d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });
  return d.toLocaleDateString("fr-FR", { day: "2-digit", month: "2-digit" }) + " " +
    d.toLocaleTimeString("fr-FR", { hour: "2-digit", minute: "2-digit" });
}

async function refreshTemplateChatMessages() {
  if (!canUseTemplateChat()) return;
  try {
    const data = await apiRequest("list_template_chat_messages", {
      projectId: state.currentProject.id,
      query: { template_id: state.cal.templateId },
    });
    state.templateChatTableReady = true;
    renderTemplateChatMessages(data.messages || []);
  } catch (err) {
    if (String(err.message || "").includes("migration")) {
      state.templateChatTableReady = false;
      updateChatUi();
    }
    console.warn("Template chat", err);
  }
}

function syncTemplateChatAfterTemplateChange() {
  updateChatPanelTitle();
  updateChatUi();
  if (state.chat.open) {
    refreshTemplateChatMessages();
  }
}

function startChatPolling() {
  stopChatPolling();
  if (!canUseTemplateChat()) return;
  state.chat.pollTimer = setInterval(() => {
    if (state.chat.open) refreshTemplateChatMessages();
  }, 12000);
}

function stopChatPolling() {
  if (state.chat.pollTimer) {
    clearInterval(state.chat.pollTimer);
    state.chat.pollTimer = null;
  }
}

/* ============================================================================
 *  PARTAGE DE PROJETS
 * ========================================================================== */
let inviteSearchTimer = null;

function inviteProjectId() {
  return state.managedProject?.id || state.currentProject?.id || null;
}

function openInviteMemberModal() {
  const projectId = inviteProjectId();
  if (!projectId) return;
  const name = state.managedProject?.name || state.currentProject?.name || "Projet";
  if (els.inviteMemberSubtitle) {
    els.inviteMemberSubtitle.textContent = `Projet « ${name} » — recherchez un pseudo (min. 2 caractères).`;
  }
  if (els.inviteUserSearch) els.inviteUserSearch.value = "";
  if (els.inviteUserResults) els.inviteUserResults.innerHTML = "";
  if (els.inviteMemberStatus) els.inviteMemberStatus.hidden = true;
  if (els.inviteSearchHint) els.inviteSearchHint.textContent = "Saisissez au moins 2 caractères.";
  if (els.inviteMemberModal) els.inviteMemberModal.hidden = false;
  els.inviteUserSearch?.focus();
}

function closeInviteMemberModal() {
  if (els.inviteMemberModal) els.inviteMemberModal.hidden = true;
}

async function openInvitationsInbox() {
  if (!state.sharingEnabled) return;
  els.invitationsModal.hidden = false;
  els.invitationsList.innerHTML = "";
  els.invitationsEmpty.hidden = true;
  try {
    const data = await apiRequest("list_invitations");
    updateInvitationsBadge(data.pending_count ?? 0);
    renderInvitationsList(data.invitations || []);
  } catch (err) {
    els.invitationsList.innerHTML = `<li class="manage-empty">${escapeHtml(err.message)}</li>`;
  }
}

function closeInvitationsInbox() {
  if (els.invitationsModal) els.invitationsModal.hidden = true;
}

function renderInvitationsList(invitations) {
  if (!invitations.length) {
    els.invitationsList.innerHTML = "";
    els.invitationsEmpty.hidden = false;
    return;
  }
  els.invitationsEmpty.hidden = true;
  els.invitationsList.innerHTML = invitations.map((inv) => `
    <li class="invitation-item" data-invitation-id="${inv.id}">
      <div class="invitation-meta">
        <strong>${escapeHtml(inv.project_name)}</strong>
        <span>Invité par ${escapeHtml(inv.inviter_username)} · ${escapeHtml(memberRoleLabel(inv.member_role || "editor"))} · ${escapeHtml(formatDate(inv.created_at))}</span>
      </div>
      <div class="invitation-actions">
        <button type="button" class="btn btn-primary btn-sm" data-inv-accept>Accepter</button>
        <button type="button" class="btn btn-ghost btn-sm" data-inv-decline>Refuser</button>
      </div>
    </li>
  `).join("");
}

async function refreshProjectMembersPanel() {
  if (!state.currentProject) return null;
  updateProjectMembersSectionVisibility();
  if (!state.sharingEnabled) {
    state.projectMemberCount = 1;
    state.templateChatEnabled = false;
    updateChatUi();
    if (els.projectMembersList) {
      els.projectMembersList.innerHTML =
        `<li class="manage-empty">Partage non activé — exécutez install/migrations/migrate_project_sharing.php sur le serveur.</li>`;
    }
    if (els.projectPendingBlock) els.projectPendingBlock.hidden = true;
    if (els.projectMembersInviteBtn) els.projectMembersInviteBtn.hidden = true;
    return null;
  }
  const projectId = state.currentProject.id;
  const canManage = isProjectOwner(state.currentProject);

  if (els.projectMembersHint) {
    els.projectMembersHint.textContent = canManage
      ? "Invitez des personnes et gérez leurs droits sur ce projet."
      : "Personnes ayant accès à ce projet (lecture ou édition).";
  }

  try {
    if (els.projectMembersStatus) els.projectMembersStatus.hidden = true;
    const membersData = await apiRequest("list_project_members", { projectId });
    const members = membersData.members || [];
    let invitations = [];
    if (canManage) {
      const invData = await apiRequest("list_project_invitations", { projectId });
      invitations = invData.invitations || [];
    }

    const membersHtml = members.length
      ? members.map((m) => renderMemberItemHtml(m, canManage)).join("")
      : `<li class="manage-empty">Vous seul avez accès — invitez un membre pour partager.</li>`;

    if (els.projectMembersList) els.projectMembersList.innerHTML = membersHtml;
    if (els.manageMembersList) els.manageMembersList.innerHTML = membersHtml;

    if (els.projectPendingBlock) els.projectPendingBlock.hidden = !canManage;
    if (els.projectPendingList && canManage) {
      els.projectPendingList.innerHTML = invitations.length
        ? invitations.map((inv) => renderPendingInviteHtml(inv, true)).join("")
        : `<li class="manage-empty">Aucune invitation en attente.</li>`;
    }

    state.projectMemberCount = members.length;
    state.templateChatEnabled = members.length >= 2;
    updateChatUi();
    if (state.chat.open && canUseTemplateChat()) refreshTemplateChatMessages();

    return { members, invitations };
  } catch (err) {
    const msg = `<li class="manage-empty">${escapeHtml(err.message)}</li>`;
    if (els.projectMembersList) els.projectMembersList.innerHTML = msg;
    if (els.manageMembersList) els.manageMembersList.innerHTML = msg;
    if (els.projectMembersStatus) {
      els.projectMembersStatus.textContent = err.message;
      els.projectMembersStatus.className = "project-members-status err";
      els.projectMembersStatus.hidden = false;
    }
    return null;
  }
}

async function loadProjectMembers(projectId, canManage) {
  if (!els.manageMembersList && !els.projectMembersList) return;
  if (state.currentProject && String(state.currentProject.id) === String(projectId)) {
    await refreshProjectMembersPanel();
    return;
  }
  try {
    const data = await apiRequest("list_project_members", { projectId });
    const members = data.members || [];
    const html = members.length
      ? members.map((m) => renderMemberItemHtml(m, canManage)).join("")
      : `<li class="manage-empty">Aucun membre invité pour l'instant.</li>`;
    if (els.manageMembersList) els.manageMembersList.innerHTML = html;
  } catch (err) {
    if (els.manageMembersList) {
      els.manageMembersList.innerHTML = `<li class="manage-empty">${escapeHtml(err.message)}</li>`;
    }
  }
}

async function handleMemberRoleChange(userId, role) {
  const projectId = memberPanelProjectId();
  if (!projectId) return;
  await apiRequest("update_project_member_role", {
    method: "POST",
    projectId,
    body: { user_id: userId, role },
  });
  await refreshProjectMembersPanel();
  if (state.managedProject) await loadProjectMembers(state.managedProject.id, true);
}

async function handleMemberRemove(userId) {
  const projectId = memberPanelProjectId();
  if (!projectId) return;
  if (!confirm("Retirer ce membre du projet ?")) return;
  await apiRequest("remove_project_member", {
    method: "POST",
    projectId,
    body: { user_id: userId },
  });
  await refreshProjectMembersPanel();
  if (state.managedProject) await loadProjectMembers(state.managedProject.id, true);
}

async function handleMemberTransfer(userId, username) {
  const projectId = memberPanelProjectId();
  if (!projectId) return;
  if (!confirm(`Transférer la propriété du projet à « ${username} » ? Vous deviendrez éditeur.`)) return;
  await apiRequest("transfer_project_owner", {
    method: "POST",
    projectId,
    body: { new_owner_user_id: userId },
  });
  if (state.currentProject && String(state.currentProject.id) === String(projectId)) {
    state.currentProject.my_role = "editor";
    state.currentProject.owner_user_id = userId;
    state.currentProject.is_shared = true;
    state.currentProject.can_edit = true;
    updateInviteButtonVisibility();
    applyProjectReadOnlyMode();
  }
  if (state.managedProject && String(state.managedProject.id) === String(projectId)) {
    state.managedProject.my_role = "editor";
    state.managedProject.owner_user_id = userId;
  }
  await refreshProjectMembersPanel();
  if (state.managedProject) await loadProjectMembers(state.managedProject.id, false);
  await loadProjects();
}

async function handleInviteCancel(invitationId) {
  if (!state.currentProject) return;
  if (!confirm("Annuler cette invitation ?")) return;
  await apiRequest("cancel_project_invitation", {
    method: "POST",
    projectId: state.currentProject.id,
    body: { invitation_id: invitationId },
  });
  await refreshProjectMembersPanel();
}

async function runInviteUserSearch(query) {
  const projectId = inviteProjectId();
  if (!projectId || query.length < 2) {
    els.inviteUserResults.innerHTML = "";
    els.inviteSearchHint.textContent = "Saisissez au moins 2 caractères.";
    return;
  }
  els.inviteSearchHint.textContent = "Recherche…";
  try {
    const data = await apiRequest("search_users", { projectId, query: { q: query } });
    const users = data.users || [];
    if (!users.length) {
      els.inviteUserResults.innerHTML = "";
      els.inviteSearchHint.textContent = "Aucun utilisateur trouvé.";
      return;
    }
    els.inviteSearchHint.textContent = `${users.length} résultat${users.length > 1 ? "s" : ""}`;
    els.inviteUserResults.innerHTML = users.map((u) => `
      <li class="invite-user-item">
        <div class="invite-user-meta">
          <strong>${escapeHtml(u.username)}</strong>
          ${u.display_name ? `<span>${escapeHtml(u.display_name)}</span>` : ""}
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-invite-user="${u.id}">Inviter</button>
      </li>
    `).join("");
  } catch (err) {
    els.inviteSearchHint.textContent = err.message;
    els.inviteUserResults.innerHTML = "";
  }
}

/* ============================================================================
 *  ÉVÉNEMENTS
 * ========================================================================== */
els.projectCreateForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  const name = els.projectNameInput.value.trim();
  if (!name) return;

  els.projectStatus.textContent = "Création du projet...";
  els.projectStatus.hidden = false;
  try {
    await createProject(name);
    els.projectNameInput.value = "";
  } catch (err) {
    console.error(err);
    els.projectStatus.textContent = "Impossible de créer le projet : " + err.message;
  }
});

els.projectList.addEventListener("change", (e) => {
  if (!state.projectSelectMode) return;
  const cb = e.target.closest("[data-project-select]");
  if (!cb) return;
  setProjectSelected(cb.value, cb.checked);
});

els.projectList.addEventListener("click", (e) => {
  const card = e.target.closest(".project-folder");
  if (!card) return;

  if (state.projectSelectMode) {
    if (e.target.closest("[data-project-select]")) return;
    if (card.dataset.canDelete !== "1") return;
    const id = card.dataset.projectId;
    const next = !state.selectedProjectIds.has(id);
    setProjectSelected(id, next);
    return;
  }

  const project = normalizeProjectFromTile(card);
  if (!project) return;
  if (e.target.closest("[data-project-duplicate]")) {
    duplicateProject(project);
    return;
  }
  if (e.target.closest("[data-project-manage]")) {
    openProjectManager(project);
    return;
  }
  if (e.target.closest("[data-project-template-new]")) {
    promptProjectTemplateUpload(project.id);
    return;
  }
  const templateBtn = e.target.closest("[data-project-template-open]");
  if (templateBtn) {
    openProject(project, templateBtn.dataset.projectTemplateOpen);
    return;
  }
  if (e.target.closest("[data-project-toggle]")) {
    toggleProjectExpand(project);
  }
});

if (els.projectTemplateUploadInput) {
  els.projectTemplateUploadInput.addEventListener("change", async (e) => {
    const file = e.target.files[0];
    e.target.value = "";
    const projectId = state.templateUploadProjectId;
    state.templateUploadProjectId = null;
    if (!file || !projectId) return;
    await uploadTemplateToExpandedProject(projectId, file);
  });
}

if (els.projectsToggleSelectBtn) {
  els.projectsToggleSelectBtn.addEventListener("click", () => enterProjectSelectMode());
}
if (els.projectsBulkCancelBtn) {
  els.projectsBulkCancelBtn.addEventListener("click", () => exitProjectSelectMode());
}
if (els.projectsSelectAll) {
  els.projectsSelectAll.addEventListener("change", (e) => {
    toggleSelectAllDeletable(e.target.checked);
  });
}
if (els.projectsBulkDeleteBtn) {
  els.projectsBulkDeleteBtn.addEventListener("click", () => deleteSelectedProjects());
}

if (els.accountRailBtn) {
  els.accountRailBtn.addEventListener("click", () => toggleAccountPanel());
}
if (els.accountPanelClose) {
  els.accountPanelClose.addEventListener("click", () => closeAccountPanel());
}
if (els.accountLogoutBtn) {
  els.accountLogoutBtn.addEventListener("click", () => handleLogout());
}
if (els.accountInvitationsBtn) {
  els.accountInvitationsBtn.addEventListener("click", () => {
    closeAccountPanel();
    openInvitationsInbox();
  });
}
if (els.accountSaveNameBtn) {
  els.accountSaveNameBtn.addEventListener("click", async () => {
    if (!state.currentUser) return;
    setAccountPanelStatus("");
    els.accountSaveNameBtn.disabled = true;
    try {
      const data = await apiRequest("update_profile", {
        method: "POST",
        body: { display_name: els.accountDisplayName?.value?.trim() || "" },
      });
      state.currentUser = data.user;
      applyCurrentUserToUi(state.currentUser);
      setAccountPanelStatus("Nom enregistré.", "success");
    } catch (err) {
      setAccountPanelStatus(err.message || "Erreur.", "error");
    } finally {
      els.accountSaveNameBtn.disabled = false;
    }
  });
}
if (els.accountChangePasswordBtn) {
  els.accountChangePasswordBtn.addEventListener("click", async () => {
    if (!state.currentUser) return;
    const current = els.accountCurrentPassword?.value || "";
    const next = els.accountNewPassword?.value || "";
    const confirm = els.accountConfirmPassword?.value || "";
    setAccountPanelStatus("");
    if (!current || !next) {
      setAccountPanelStatus("Renseignez le mot de passe actuel et le nouveau.", "error");
      return;
    }
    if (next !== confirm) {
      setAccountPanelStatus("Les nouveaux mots de passe ne correspondent pas.", "error");
      return;
    }
    els.accountChangePasswordBtn.disabled = true;
    try {
      await apiRequest("change_password", {
        method: "POST",
        body: { current_password: current, new_password: next },
      });
      if (els.accountCurrentPassword) els.accountCurrentPassword.value = "";
      if (els.accountNewPassword) els.accountNewPassword.value = "";
      if (els.accountConfirmPassword) els.accountConfirmPassword.value = "";
      setAccountPanelStatus("Mot de passe modifié.", "success");
    } catch (err) {
      setAccountPanelStatus(err.message || "Erreur.", "error");
    } finally {
      els.accountChangePasswordBtn.disabled = false;
    }
  });
}
if (els.invitationsModal) {
  els.invitationsModal.addEventListener("click", (e) => {
    if (e.target.closest("[data-inv-close]")) closeInvitationsInbox();
  });
  els.invitationsList.addEventListener("click", async (e) => {
    const item = e.target.closest(".invitation-item");
    if (!item) return;
    const id = Number(item.dataset.invitationId);
    if (!id) return;
    try {
      if (e.target.closest("[data-inv-accept]")) {
        const data = await apiRequest("accept_invitation", {
          method: "POST",
          body: { invitation_id: id },
        });
        closeInvitationsInbox();
        await loadProjects();
        if (data.project) {
          const project = {
            ...data.project,
            my_role: data.project.my_role || "editor",
            is_shared: true,
            can_edit: data.project.can_edit !== false,
          };
          state.expandedProjectId = String(project.id);
          renderProjects(state.cachedProjects);
          await refreshExpandedProjectTemplates(project);
        }
        return;
      }
      if (e.target.closest("[data-inv-decline]")) {
        const data = await apiRequest("decline_invitation", {
          method: "POST",
          body: { invitation_id: id },
        });
        updateInvitationsBadge(data.pending_count ?? 0);
        const data2 = await apiRequest("list_invitations");
        renderInvitationsList(data2.invitations || []);
      }
    } catch (err) {
      showError(err.message);
    }
  });
}

if (els.inviteMemberBtn) els.inviteMemberBtn.addEventListener("click", () => openInviteMemberModal());
if (els.manageInviteBtn) els.manageInviteBtn.addEventListener("click", () => openInviteMemberModal());
if (els.inviteMemberModal) {
  els.inviteMemberModal.addEventListener("click", (e) => {
    if (e.target.closest("[data-invite-close]")) closeInviteMemberModal();
  });
  els.inviteUserSearch?.addEventListener("input", (e) => {
    const q = e.target.value.trim().toLowerCase();
    clearTimeout(inviteSearchTimer);
    inviteSearchTimer = setTimeout(() => runInviteUserSearch(q), 280);
  });
  els.inviteUserResults?.addEventListener("click", async (e) => {
    const btn = e.target.closest("[data-invite-user]");
    if (!btn) return;
    const projectId = inviteProjectId();
    const userId = Number(btn.dataset.inviteUser);
    if (!projectId || !userId) return;
    els.inviteMemberStatus.hidden = false;
    els.inviteMemberStatus.className = "invite-member-status";
    els.inviteMemberStatus.textContent = "Envoi de l'invitation…";
    try {
      const memberRole = els.inviteMemberRole?.value || "editor";
      const data = await apiRequest("invite_project_member", {
        method: "POST",
        projectId,
        body: { user_id: userId, member_role: memberRole },
      });
      els.inviteMemberStatus.className = "invite-member-status ok";
      els.inviteMemberStatus.textContent = `Invitation envoyée à ${data.invitee_username}.`;
      btn.disabled = true;
      await refreshProjectMembersPanel();
      if (state.managedProject) await loadProjectMembers(state.managedProject.id, true);
    } catch (err) {
      els.inviteMemberStatus.className = "invite-member-status err";
      els.inviteMemberStatus.textContent = err.message;
    }
  });
}

if (els.appWorkspace) {
  els.appWorkspace.addEventListener("click", (e) => {
    if (e.target.closest("#chatRailBtn, .open-chat-btn")) toggleChatPanel();
  });
}
if (els.chatPanelClose) els.chatPanelClose.addEventListener("click", () => closeChatPanel());

if (els.chatMessages) {
  els.chatMessages.addEventListener("click", async (e) => {
    const btn = e.target.closest("[data-delete-msg]");
    if (!btn || !canUseTemplateChat()) return;
    const messageId = Number(btn.dataset.deleteMsg);
    if (!messageId || !confirm("Supprimer ce message ?")) return;
    try {
      await apiRequest("delete_template_chat_message", {
        method: "POST",
        projectId: state.currentProject.id,
        body: {
          template_id: Number(state.cal.templateId),
          message_id: messageId,
        },
      });
      await refreshTemplateChatMessages();
    } catch (err) {
      showError(err.message);
    }
  });
}

if (els.chatSendForm) {
  els.chatSendForm.addEventListener("submit", async (e) => {
    e.preventDefault();
    const body = els.chatMessageInput?.value?.trim();
    if (!body || !canUseTemplateChat()) return;
    try {
      await apiRequest("send_template_chat_message", {
        method: "POST",
        projectId: state.currentProject.id,
        body: {
          template_id: Number(state.cal.templateId),
          body,
        },
      });
      els.chatMessageInput.value = "";
      await refreshTemplateChatMessages();
    } catch (err) {
      showError(err.message);
    }
  });
}

if (els.manageDuplicateProjectBtn) {
  els.manageDuplicateProjectBtn.addEventListener("click", async () => {
    if (!state.managedProject) return;
    closeProjectManager();
    await duplicateProject(state.managedProject);
  });
}

if (els.duplicateProjectModal) {
  els.duplicateProjectModal.addEventListener("click", (e) => {
    if (e.target.closest("[data-dup-close]")) closeDuplicateProjectModal(null);
  });
}
if (els.duplicateCopyMembers && els.duplicateCopyChat) {
  els.duplicateCopyMembers.addEventListener("change", () => {
    const on = els.duplicateCopyMembers.checked;
    els.duplicateCopyChat.disabled = !on;
    if (!on) els.duplicateCopyChat.checked = false;
  });
}
if (els.duplicateProjectForm) {
  els.duplicateProjectForm.addEventListener("submit", (e) => {
    e.preventDefault();
    const name = els.duplicateProjectName?.value.trim() || "";
    if (!name) {
      showError("Le nom du projet est obligatoire.");
      return;
    }
    closeDuplicateProjectModal({
      name,
      copyMembers: !!els.duplicateCopyMembers?.checked,
      copyChat: !!els.duplicateCopyChat?.checked,
    });
  });
}

if (els.csvPreviewModal) {
  els.csvPreviewModal.addEventListener("click", (e) => {
    if (e.target.closest("[data-csv-preview-close]")) closeCsvPreviewModal(false);
  });
}
if (els.csvPreviewConfirmBtn) {
  els.csvPreviewConfirmBtn.addEventListener("click", () => closeCsvPreviewModal(true));
}

function bindMembersPanelActions(root) {
  if (!root) return;
  root.addEventListener("change", async (e) => {
    const sel = e.target.closest("[data-member-role]");
    if (!sel) return;
    const userId = Number(sel.dataset.userId);
    const role = sel.value;
    if (!userId) return;
    try {
      await handleMemberRoleChange(userId, role);
    } catch (err) {
      showError(err.message);
      await refreshProjectMembersPanel();
    }
  });
  root.addEventListener("click", async (e) => {
    const removeBtn = e.target.closest("[data-member-remove]");
    if (removeBtn) {
      const userId = Number(removeBtn.dataset.userId);
      if (!userId) return;
      try {
        await handleMemberRemove(userId);
      } catch (err) {
        showError(err.message);
      }
      return;
    }
    const transferBtn = e.target.closest("[data-member-transfer]");
    if (transferBtn) {
      const userId = Number(transferBtn.dataset.userId);
      const username = transferBtn.dataset.username || "?";
      if (!userId) return;
      try {
        await handleMemberTransfer(userId, username);
      } catch (err) {
        showError(err.message);
        await refreshProjectMembersPanel();
      }
      return;
    }
    const cancelBtn = e.target.closest("[data-invite-cancel]");
    if (cancelBtn) {
      const invitationId = Number(cancelBtn.dataset.invitationId);
      if (!invitationId) return;
      try {
        await handleInviteCancel(invitationId);
      } catch (err) {
        showError(err.message);
      }
    }
  });
}

bindMembersPanelActions(els.manageMembersList);
bindMembersPanelActions(els.projectMembersList);
bindMembersPanelActions(els.projectPendingList);

if (els.projectMembersInviteBtn) {
  els.projectMembersInviteBtn.addEventListener("click", () => openInviteMemberModal());
}

els.projectManageModal.addEventListener("click", (e) => {
  if (e.target.closest("[data-pm-close]")) closeProjectManager();
});

els.manageAddCsvBtn.addEventListener("click", () => els.manageCsvInput.click());
els.manageCsvInput.addEventListener("change", async (e) => {
  const file = e.target.files[0];
  e.target.value = "";
  if (!file || !state.managedProject) return;
  if (!isSupportedDataFile(file)) {
    els.projectManageStatus.textContent = "Choisissez un fichier CSV ou JSON.";
    els.projectManageStatus.hidden = false;
    return;
  }
  els.projectManageStatus.textContent = "Ajout du fichier...";
  els.projectManageStatus.hidden = false;
  try {
    const result = await importCsvFileToProject(state.managedProject.id, file, els.projectManageStatus);
    if (!result) return;
    await refreshProjectManager();
  } catch (err) {
    console.error(err);
    els.projectManageStatus.textContent = "Impossible d'ajouter le fichier : " + err.message;
    els.projectManageStatus.hidden = false;
  }
});

els.manageAddTemplateBtn.addEventListener("click", () => els.manageTemplateInput.click());
els.manageTemplateInput.addEventListener("change", async (e) => {
  const file = e.target.files[0];
  e.target.value = "";
  if (!file || !state.managedProject) return;
  if (!/\.pdf$/i.test(file.name) && file.type !== "application/pdf") {
    els.projectManageStatus.textContent = "Choisissez un fichier PDF.";
    els.projectManageStatus.hidden = false;
    return;
  }
  els.projectManageStatus.textContent = "Ajout du modèle...";
  els.projectManageStatus.hidden = false;
  try {
    await apiUploadTemplate(state.managedProject.id, file);
    await refreshProjectManager();
  } catch (err) {
    console.error(err);
    els.projectManageStatus.textContent = "Impossible d'ajouter le modèle : " + err.message;
    els.projectManageStatus.hidden = false;
  }
});

els.manageCsvList.addEventListener("click", async (e) => {
  const button = e.target.closest("[data-delete-csv]");
  if (!button || !state.managedProject) return;
  if (!confirm("Supprimer ce fichier du serveur ?")) return;
  await apiDeleteCsv(state.managedProject.id, button.dataset.deleteCsv);
  await refreshProjectManager();
});

els.manageTemplateList.addEventListener("click", async (e) => {
  const button = e.target.closest("[data-delete-template]");
  if (!button || !state.managedProject) return;
  if (!confirm("Supprimer ce modèle du serveur ?")) return;
  await apiDeleteTemplate(state.managedProject.id, button.dataset.deleteTemplate);
  await refreshProjectManager();
});

els.manageRenameProjectBtn.addEventListener("click", async () => {
  if (!state.managedProject) return;
  const name = els.manageProjectNameInput.value.trim();
  if (!name) return;
  try {
    const project = await apiRenameProject(state.managedProject.id, name);
    state.managedProject.name = project.name;
    els.projectManageTitle.textContent = `Modifier « ${project.name} »`;
    await loadProjects();
  } catch (err) {
    console.error(err);
    els.projectManageStatus.textContent = "Impossible de renommer le projet : " + err.message;
    els.projectManageStatus.hidden = false;
  }
});

els.manageDeleteProjectBtn.addEventListener("click", async () => {
  if (!state.managedProject) return;
  if (!confirm(`Supprimer définitivement le projet « ${state.managedProject.name} » et tous ses fichiers ?`)) return;
  try {
    await apiDeleteProject(state.managedProject.id);
    closeProjectManager();
    await loadProjects();
  } catch (err) {
    console.error(err);
    els.projectManageStatus.textContent = "Impossible de supprimer le projet : " + err.message;
    els.projectManageStatus.hidden = false;
  }
});

els.backProjectsBtn.addEventListener("click", showProjectMenu);

els.csvBtn.addEventListener("click", (e) => { e.stopPropagation(); els.csvInput.click(); });
els.csvInput.addEventListener("change", (e) => { handleDataFile(e.target.files[0]); e.target.value = ""; });
els.csvSelect.addEventListener("change", (e) => { if (e.target.value) loadCsvImport(e.target.value, state.projectToken); });
els.csvStrip.addEventListener("click", (e) => {
  const chip = e.target.closest("[data-csv-id]");
  if (chip) loadCsvImport(chip.dataset.csvId, state.projectToken);
});
els.importFontBtn.addEventListener("click", () => els.fontInput.click());
els.fontInput.addEventListener("change", (e) => { handleFontFile(e.target.files[0]); e.target.value = ""; });
els.customFontsList.addEventListener("click", (e) => {
  const del = e.target.closest(".font-del");
  if (del) deleteCustomFont(del.dataset.del);
});

function setupDnd(card, handler) {
  ["dragenter", "dragover"].forEach((evt) => card.addEventListener(evt, (e) => { e.preventDefault(); card.classList.add("dragover"); }));
  ["dragleave", "drop"].forEach((evt) => card.addEventListener(evt, (e) => { e.preventDefault(); card.classList.remove("dragover"); }));
  card.addEventListener("drop", (e) => handler(e.dataTransfer.files && e.dataTransfer.files[0]));
}
setupDnd(els.csvCard, handleDataFile);

els.searchInput.addEventListener("input", (e) => { state.query = e.target.value; renderTable(); });
els.exportBtn.addEventListener("click", exportCSV);
els.themeToggle.addEventListener("click", () => {
  applyTheme(document.documentElement.dataset.theme === "dark" ? "light" : "dark");
});

/* ============================================================================
 *  DÉMARRAGE
 * ========================================================================== */
els.loginToggleMode.addEventListener("click", () => {
  setLoginMode(loginMode === "login" ? "register" : "login");
  els.loginError.hidden = true;
});

els.loginForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  els.loginError.hidden = true;
  const username = els.loginUsername.value.trim();
  const password = els.loginPassword.value;
  try {
    const action = loginMode === "register" ? "register" : "login";
    if (action === "register" && !registrationEnabled) {
      throw new Error("Inscription publique désactivée. Contactez un administrateur.");
    }
    const data = await apiRequest(action, {
      method: "POST",
      body: { username, password },
    });
    els.loginPassword.value = "";
    showMainApp(data.user);
    if (data.csrf_token) setCsrfToken(data.csrf_token);
    await loadProjects();
  } catch (err) {
    els.loginError.textContent = err.message || "Erreur de connexion.";
    els.loginError.hidden = false;
  }
});

async function handleLogout() {
  closeAccountPanel();
  await logout();
}

(async function init() {
  applyTheme(localStorage.getItem("etiquettes-theme") || "light");
  setLoginMode("login");
  try {
    const status = await checkAuthStatus();
    setCsrfToken(status.csrf_token);
    updateRegistrationUi(status.registration_enabled);
    if (!status.authenticated) {
      showLoginScreen();
      return;
    }
    showMainApp(status.user);
    await loadProjects();
  } catch (err) {
    console.error(err);
    showLoginScreen(err.message || "Impossible de contacter le serveur.");
  }
})();

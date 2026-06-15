"use strict";

const API_URL = "api.php";

const els = {
  adminLoginScreen: document.getElementById("adminLoginScreen"),
  adminLoginForm: document.getElementById("adminLoginForm"),
  adminUsername: document.getElementById("adminUsername"),
  adminPassword: document.getElementById("adminPassword"),
  adminLoginError: document.getElementById("adminLoginError"),
  adminApp: document.getElementById("adminApp"),
  adminLoggedAs: document.getElementById("adminLoggedAs"),
  adminLogoutBtn: document.getElementById("adminLogoutBtn"),
  usersTableBody: document.getElementById("usersTableBody"),
  projectsTableBody: document.getElementById("projectsTableBody"),
  adminUserCount: document.getElementById("adminUserCount"),
  adminUsersPasswordNote: document.getElementById("adminUsersPasswordNote"),
  adminProjectCount: document.getElementById("adminProjectCount"),
  userSearchInput: document.getElementById("userSearchInput"),
  projectOwnerFilter: document.getElementById("projectOwnerFilter"),
  createUserBtn: document.getElementById("createUserBtn"),
  importPasswordsBtn: document.getElementById("importPasswordsBtn"),
  importPasswordsInput: document.getElementById("importPasswordsInput"),
  resetUnknownPasswordsBtn: document.getElementById("resetUnknownPasswordsBtn"),
  createProjectBtn: document.getElementById("createProjectBtn"),
  userModal: document.getElementById("userModal"),
  userModalTitle: document.getElementById("userModalTitle"),
  userModalForm: document.getElementById("userModalForm"),
  userModalId: document.getElementById("userModalId"),
  userModalUsername: document.getElementById("userModalUsername"),
  userModalDisplayName: document.getElementById("userModalDisplayName"),
  userModalPassword: document.getElementById("userModalPassword"),
  userModalPasswordLabel: document.getElementById("userModalPasswordLabel"),
  userModalPasswordHint: document.getElementById("userModalPasswordHint"),
  userModalPasswordToggle: document.getElementById("userModalPasswordToggle"),
  userModalPasswordGenerate: document.getElementById("userModalPasswordGenerate"),
  userModalActive: document.getElementById("userModalActive"),
  userModalAdmin: document.getElementById("userModalAdmin"),
  userModalError: document.getElementById("userModalError"),
  userModalDeleteBtn: document.getElementById("userModalDeleteBtn"),
  projectModal: document.getElementById("projectModal"),
  projectModalTitle: document.getElementById("projectModalTitle"),
  projectModalSubtitle: document.getElementById("projectModalSubtitle"),
  projectModalId: document.getElementById("projectModalId"),
  projectModalName: document.getElementById("projectModalName"),
  projectModalOwner: document.getElementById("projectModalOwner"),
  projectModalMetaForm: document.getElementById("projectModalMetaForm"),
  projectModalError: document.getElementById("projectModalError"),
  projectModalDeleteBtn: document.getElementById("projectModalDeleteBtn"),
  projectOpenAppLink: document.getElementById("projectOpenAppLink"),
  projectCsvList: document.getElementById("projectCsvList"),
  projectPdfList: document.getElementById("projectPdfList"),
  projectFontList: document.getElementById("projectFontList"),
  projectAddCsvBtn: document.getElementById("projectAddCsvBtn"),
  projectCsvInput: document.getElementById("projectCsvInput"),
  projectAddPdfBtn: document.getElementById("projectAddPdfBtn"),
  projectPdfInput: document.getElementById("projectPdfInput"),
  projectAddFontBtn: document.getElementById("projectAddFontBtn"),
  projectFontInput: document.getElementById("projectFontInput"),
  createProjectModal: document.getElementById("createProjectModal"),
  createProjectForm: document.getElementById("createProjectForm"),
  createProjectName: document.getElementById("createProjectName"),
  createProjectOwner: document.getElementById("createProjectOwner"),
  createProjectError: document.getElementById("createProjectError"),
  userActivityPanel: document.getElementById("userActivityPanel"),
  userActivityNotice: document.getElementById("userActivityNotice"),
  userLastLogin: document.getElementById("userLastLogin"),
  userActiveSessions: document.getElementById("userActiveSessions"),
  userLoginHistory: document.getElementById("userLoginHistory"),
  runSiteTestsBtn: document.getElementById("runSiteTestsBtn"),
  adminTestResults: document.getElementById("adminTestResults"),
  adminTestStatus: document.getElementById("adminTestStatus"),
  adminTestSummary: document.getElementById("adminTestSummary"),
  adminGroupsMeta: document.getElementById("adminGroupsMeta"),
  adminGroupsNotice: document.getElementById("adminGroupsNotice"),
  adminGroupsBody: document.getElementById("adminGroupsBody"),
  adminChatNotice: document.getElementById("adminChatNotice"),
  adminChatBody: document.getElementById("adminChatBody"),
  adminMaintMeta: document.getElementById("adminMaintMeta"),
  refreshMaintBtn: document.getElementById("refreshMaintBtn"),
  maintStoragePanel: document.getElementById("maintStoragePanel"),
  maintProjectsPanel: document.getElementById("maintProjectsPanel"),
  maintGroupsPanel: document.getElementById("maintGroupsPanel"),
  maintMessagesPanel: document.getElementById("maintMessagesPanel"),
  maintInactivePanel: document.getElementById("maintInactivePanel"),
  maintUsersPanel: document.getElementById("maintUsersPanel"),
  maintDashboardPanel: document.getElementById("maintDashboardPanel"),
  maintDashboardAlerts: document.getElementById("maintDashboardAlerts"),
  maintDashboardSummary: document.getElementById("maintDashboardSummary"),
  maintDashboardNote: document.getElementById("maintDashboardNote"),
  maintAuditPanel: document.getElementById("maintAuditPanel"),
  maintAuditMeta: document.getElementById("maintAuditMeta"),
  maintAuditList: document.getElementById("maintAuditList"),
  refreshAuditBtn: document.getElementById("refreshAuditBtn"),
  exportUsersBtn: document.getElementById("exportUsersBtn"),
  maintStorageSummary: document.getElementById("maintStorageSummary"),
  maintStorageVolumeNote: document.getElementById("maintStorageVolumeNote"),
  maintStorageProjects: document.getElementById("maintStorageProjects"),
  cleanupOrphansBtn: document.getElementById("cleanupOrphansBtn"),
  cleanupOwnerlessProjectsBtn: document.getElementById("cleanupOwnerlessProjectsBtn"),
  cleanupOwnerlessProjectsBtnProjects: document.getElementById("cleanupOwnerlessProjectsBtnProjects"),
  maintMessagesSummary: document.getElementById("maintMessagesSummary"),
  maintTemplateChats: document.getElementById("maintTemplateChats"),
  inactiveDaysFilter: document.getElementById("inactiveDaysFilter"),
  inactiveModeFilter: document.getElementById("inactiveModeFilter"),
  inactiveSelectAllBtn: document.getElementById("inactiveSelectAllBtn"),
  bulkDeactivateBtn: document.getElementById("bulkDeactivateBtn"),
  bulkDeleteInactiveBtn: document.getElementById("bulkDeleteInactiveBtn"),
  maintInactiveSummary: document.getElementById("maintInactiveSummary"),
  maintInactiveList: document.getElementById("maintInactiveList"),
  conversationModal: document.getElementById("conversationModal"),
  conversationModalTitle: document.getElementById("conversationModalTitle"),
  conversationMessagesList: document.getElementById("conversationMessagesList"),
};

let currentUser = null;
let allUsers = [];
let allProjects = [];
let editingProjectId = null;
let maintActiveTab = "dashboard";
let inactiveUsersCache = [];
let storageByProjectId = {};
let adminUsersRefreshTimer = null;

function stopAdminUsersAutoRefresh() {
  if (adminUsersRefreshTimer) {
    clearInterval(adminUsersRefreshTimer);
    adminUsersRefreshTimer = null;
  }
}

function startAdminUsersAutoRefresh() {
  stopAdminUsersAutoRefresh();
  adminUsersRefreshTimer = setInterval(() => {
    if (maintActiveTab === "users") {
      reloadAdminUsersOnly().catch(() => {});
    }
  }, 20000);
}

async function reloadAdminUsersOnly() {
  const usersData = await apiRequest("admin_users");
  allUsers = usersData.users || [];
  applyFilters();
}

async function apiRequest(action, options = {}) {
  const method = options.method || "GET";
  const params = new URLSearchParams({ action });
  if (options.projectId) params.set("project_id", String(options.projectId));
  if (options.query) {
    for (const [key, value] of Object.entries(options.query)) {
      params.set(key, String(value));
    }
  }

  const fetchOptions = {
    method,
    cache: "no-store",
    credentials: "include",
  };

  if (options.formData) {
    if (options.projectId) options.formData.append("project_id", String(options.projectId));
    fetchOptions.body = options.formData;
  } else if (options.body !== undefined) {
    fetchOptions.headers = { "Content-Type": "application/json" };
    fetchOptions.body = JSON.stringify(options.body);
  }
  applyCsrfToFetchOptions(fetchOptions, method);

  const response = await fetch(`${API_URL}?${params.toString()}`, fetchOptions);
  const text = await response.text();
  let payload = {};
  try {
    payload = text ? JSON.parse(text) : {};
  } catch (e) {
    if (/Fatal error|Warning:/i.test(text)) {
      throw new Error("Erreur PHP : " + text.slice(0, 180));
    }
    throw new Error("Réponse serveur invalide.");
  }
  if (!response.ok) {
    throw new Error(payload.error || "Erreur serveur.");
  }
  return payload;
}

function showLogin(message = "") {
  els.adminLoginScreen.hidden = false;
  els.adminApp.hidden = true;
  closeAllModals();
  els.adminLoginError.hidden = !message;
  els.adminLoginError.textContent = message;
}

function showAdminApp(user) {
  currentUser = user;
  els.adminLoginScreen.hidden = true;
  els.adminApp.hidden = false;
  els.adminLoggedAs.textContent = user.username;
}

function formatDate(value) {
  if (!value) return "—";
  const date = new Date(String(value).replace(" ", "T"));
  if (Number.isNaN(date.getTime())) return value;
  return date.toLocaleString("fr-FR", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

function pill(ok, onLabel, offLabel) {
  return `<span class="admin-pill ${ok ? "ok" : "off"}">${ok ? onLabel : offLabel}</span>`;
}

function locationLine(item) {
  const loc = item?.location_label || "—";
  const ip = item?.ip_address ? escapeHtml(item.ip_address) : "—";
  return `<span class="admin-loc">${escapeHtml(loc)}</span><br><span class="admin-meta">IP ${ip}</span>`;
}

function mapsLink(lat, lon) {
  if (lat == null || lon == null) return "";
  const url = `https://www.google.com/maps?q=${encodeURIComponent(lat)},${encodeURIComponent(lon)}`;
  return ` <a href="${url}" target="_blank" rel="noopener" class="admin-file-link">Carte</a>`;
}

function normalizeSearch(value) {
  return String(value ?? "").trim().toLowerCase();
}

function filterUsers(users) {
  const q = normalizeSearch(els.userSearchInput?.value);
  if (!q) return users;
  return users.filter((u) => {
    const haystack = [String(u.id), u.username, u.display_name || ""].join(" ").toLowerCase();
    return haystack.includes(q);
  });
}

function isOwnerlessProject(project) {
  if (!project) return false;
  if (project.ownerless === true) return true;
  const id = project.owner_user_id;
  if (id != null && id !== 0) return false;
  if (project.owner_username) return false;
  return true;
}

function countOwnerlessProjects(projects = allProjects) {
  return projects.filter(isOwnerlessProject).length;
}

function refreshOwnerlessProjectsButtons(apiCount) {
  const n = Math.max(Number(apiCount) || 0, countOwnerlessProjects());
  updateOwnerlessProjectsButtons(n);
}

function filterProjects(projects) {
  const value = els.projectOwnerFilter?.value ?? "";
  if (value === "") return projects;
  if (value === "none") return projects.filter(isOwnerlessProject);
  const ownerId = Number(value);
  return projects.filter((p) => p.owner_user_id === ownerId);
}

function ownerOptionsHtml(selectedId = "", includeUnassigned = true) {
  let html = includeUnassigned ? '<option value="">Non assigné</option>' : "";
  for (const u of allUsers) {
    const sel = String(u.id) === String(selectedId) ? " selected" : "";
    html += `<option value="${u.id}"${sel}>${escapeHtml(u.username)}</option>`;
  }
  return html;
}

function populateOwnerFilter() {
  if (!els.projectOwnerFilter) return;
  const current = els.projectOwnerFilter.value;
  const hasUnassigned = allProjects.some(isOwnerlessProject);
  let html = '<option value="">Tous les propriétaires</option>';
  if (hasUnassigned) html += '<option value="none">Non assignés</option>';
  for (const u of allUsers) {
    html += `<option value="${u.id}">${escapeHtml(u.username)}</option>`;
  }
  els.projectOwnerFilter.innerHTML = html;
  const optionExists = Array.from(els.projectOwnerFilter.options).some((opt) => opt.value === current);
  els.projectOwnerFilter.value = optionExists ? current : "";
}

function parsePasswordImportText(text) {
  const lines = String(text).split(/\r?\n/).map((l) => l.trim()).filter(Boolean);
  const entries = [];
  lines.forEach((line, index) => {
    if (index === 0 && /^(pseudo|username|compte)\b/i.test(line)) return;
    const sep = line.includes(";") ? ";" : (line.includes("\t") ? "\t" : ",");
    const parts = line.split(sep).map((s) => s.trim().replace(/^["']|["']$/g, ""));
    if (parts.length >= 2 && parts[0] && parts[1]) {
      entries.push({ username: parts[0], password: parts.slice(1).join(sep) });
    }
  });
  return entries;
}

function formatPasswordListForCopy(rows) {
  return rows.map((r) => `${r.username}\t${r.password}`).join("\n");
}

function generateAdminPassword(length = 12) {
  const chars = "abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789";
  const bytes = new Uint8Array(length);
  crypto.getRandomValues(bytes);
  return Array.from(bytes, (b) => chars[b % chars.length]).join("");
}

function setUserModalPasswordVisible(visible) {
  if (!els.userModalPassword || !els.userModalPasswordToggle) return;
  els.userModalPassword.type = visible ? "text" : "password";
  els.userModalPasswordToggle.textContent = visible ? "Masquer" : "Afficher";
}

function renderUsers(users) {
  const total = allUsers.length;
  const shown = users.length;
  let countLabel = `${shown} compte${shown > 1 ? "s" : ""}`;
  if (shown !== total) countLabel = `${shown} / ${total}`;
  els.adminUserCount.textContent = countLabel;

  if (els.adminUsersPasswordNote) {
    els.adminUsersPasswordNote.innerHTML =
      "Les mots de passe ne sont jamais stockés en clair. "
      + "Lors de la création, modification ou import, copiez-les immédiatement — "
      + "ils ne pourront plus être affichés ensuite.";
  }

  if (users.length === 0) {
    els.usersTableBody.innerHTML = '<p class="admin-empty-state">Aucun compte pour cette recherche.</p>';
    return;
  }

  els.usersTableBody.innerHTML = users.map((u) => {
    const isSelf = currentUser && u.id === currentUser.id;
    const last = u.last_login;
    const connLine = last
      ? `Dernière connexion ${formatDate(last.at || u.last_login_at)} · ${escapeHtml(last.ip_address || "—")} · ${escapeHtml(last.location_label || "—")}`
      : u.last_login_at
        ? `Dernière connexion ${formatDate(u.last_login_at)}`
        : "Jamais connecté";
    const sessions = u.tracking_enabled
      ? `${u.active_session_count ?? 0} session${(u.active_session_count ?? 0) > 1 ? "s" : ""} active${(u.active_session_count ?? 0) > 1 ? "s" : ""}`
      : "";

    return `<article class="admin-user-card">
      <div class="admin-card-top">
        <div>
          <h3>${escapeHtml(u.username)}</h3>
          <p class="admin-card-sub">${escapeHtml(u.display_name || "Sans nom affiché")} · ${u.project_count} projet${u.project_count > 1 ? "s" : ""}</p>
        </div>
        <div class="admin-pill-row">
          ${pill(u.is_active, "Actif", "Inactif")}
          ${u.is_admin ? '<span class="admin-pill ok">Admin</span>' : ""}
        </div>
      </div>
      <p class="admin-card-line">${escapeHtml(connLine)}${sessions ? `<br>${escapeHtml(sessions)}` : ""}</p>
      <div class="admin-card-actions">
        <button type="button" class="btn btn-ghost btn-small-inline" data-reset-password="${u.id}">Définir mot de passe</button>
        <button type="button" class="btn btn-ghost btn-small-inline" data-edit-user="${u.id}">Modifier</button>
        <button type="button" class="btn btn-ghost btn-small-inline" data-toggle-active="${u.id}" data-active="${u.is_active ? 0 : 1}">
          ${u.is_active ? "Désactiver" : "Activer"}
        </button>
        <button type="button" class="btn btn-ghost btn-small-inline" data-toggle-admin="${u.id}" data-admin="${u.is_admin ? 0 : 1}" ${isSelf && u.is_admin ? 'disabled title="Impossible"' : ""}>
          ${u.is_admin ? "Retirer admin" : "Admin"}
        </button>
      </div>
    </article>`;
  }).join("");
}

function renderProjects(projects) {
  const total = allProjects.length;
  const shown = projects.length;
  let countLabel = `${shown} projet${shown > 1 ? "s" : ""}`;
  if (shown !== total) countLabel = `${shown} / ${total}`;
  els.adminProjectCount.textContent = countLabel;

  if (projects.length === 0) {
    els.projectsTableBody.innerHTML = '<p class="admin-empty-state">Aucun projet pour ce filtre.</p>';
    return;
  }

  els.projectsTableBody.innerHTML = projects.map((p) => {
    const owner = p.owner_username ? escapeHtml(p.owner_username) : "Non assigné";
    return `<article class="admin-project-card">
      <div class="admin-card-top">
        <div>
          <h3>${escapeHtml(p.name)}</h3>
          <p class="admin-card-sub">${owner} · ${formatDate(p.updated_at)}</p>
        </div>
      </div>
      <div class="admin-files-chips">
        <span class="admin-chip">💾 ${escapeHtml(storageByProjectId[p.id] || "—")}</span>
        <span class="admin-chip">📄 ${p.csv_count ?? 0} CSV</span>
        <span class="admin-chip">🏷️ ${p.template_count ?? 0} PDF</span>
        <span class="admin-chip">🔤 ${p.font_count ?? 0} police${(p.font_count ?? 0) > 1 ? "s" : ""}</span>
      </div>
      <div class="admin-card-actions">
        <button type="button" class="btn btn-primary btn-small-inline" data-manage-project="${p.id}">Gérer le projet</button>
      </div>
    </article>`;
  }).join("");
}

function applyFilters() {
  renderUsers(filterUsers(allUsers));
  renderProjects(filterProjects(allProjects));
}

function inviteStatusPill(status) {
  const s = String(status);
  const label = s === "pending" ? "En attente" : s === "accepted" ? "Acceptée" : "Refusée";
  return `<span class="admin-status-pill ${escapeHtml(s)}">${label}</span>`;
}

function memberRoleLabel(role) {
  if (role === "owner") return "Propriétaire";
  if (role === "viewer") return "Lecteur";
  if (role === "editor") return "Éditeur";
  return "Membre";
}

function usersNotInProjectGroup(group) {
  const ids = new Set((group.members || []).map((m) => Number(m.user_id)));
  return allUsers.filter((u) => u.is_active && !ids.has(Number(u.id)));
}

function renderProjectGroups(data) {
  if (!els.adminGroupsBody) return;
  if (!data.enabled) {
    if (els.adminGroupsNotice) {
      els.adminGroupsNotice.hidden = false;
      els.adminGroupsNotice.textContent = data.message || "Partage non disponible.";
    }
    els.adminGroupsBody.innerHTML = "";
    if (els.adminGroupsMeta) els.adminGroupsMeta.textContent = "—";
    return;
  }
  if (els.adminGroupsNotice) els.adminGroupsNotice.hidden = true;
  const groups = data.groups || [];
  const sum = data.invitations_summary || {};
  if (els.adminGroupsMeta) {
    els.adminGroupsMeta.textContent =
      `${groups.length} groupe${groups.length > 1 ? "s" : ""} · ${sum.pending ?? 0} invit. en attente`;
  }
  if (groups.length === 0) {
    els.adminGroupsBody.innerHTML =
      '<p class="admin-empty-state">Aucun projet.</p>';
    return;
  }
  els.adminGroupsBody.innerHTML = groups.map((g) => {
    const membersRows = g.members.length
      ? g.members.map((m) => {
          const removeBtn = m.is_owner
            ? ""
            : `<button type="button" class="btn btn-danger btn-small-inline" data-remove-group-member data-project-id="${g.project_id}" data-user-id="${m.user_id}">Retirer</button>`;
          return `<tr>
            <td>${escapeHtml(m.username)}</td>
            <td>${escapeHtml(memberRoleLabel(m.role || "editor"))}</td>
            <td>${m.joined_at ? formatDate(m.joined_at) : "—"}</td>
            <td class="admin-maint-actions">${removeBtn}</td>
          </tr>`;
        }).join("")
      : `<tr><td colspan="4" class="admin-meta">Aucun participant</td></tr>`;
    const availableUsers = usersNotInProjectGroup(g);
    const addMemberBlock = availableUsers.length
      ? `<div class="admin-group-add-member">
          <select class="admin-filter" data-add-member-user data-project-id="${g.project_id}" aria-label="Compte à ajouter">
            <option value="">— Choisir un compte —</option>
            ${availableUsers.map((u) => `<option value="${u.id}">${escapeHtml(u.username)}</option>`).join("")}
          </select>
          <select class="admin-filter" data-add-member-role data-project-id="${g.project_id}" aria-label="Rôle du membre">
            <option value="editor">Éditeur</option>
            <option value="viewer">Lecteur</option>
          </select>
          <button type="button" class="btn btn-primary btn-small-inline" data-add-group-member data-project-id="${g.project_id}">Ajouter sans invitation</button>
        </div>`
      : `<p class="admin-meta">Tous les comptes actifs sont déjà sur ce projet.</p>`;
    const invRows = g.invitations.length
      ? g.invitations.map((i) =>
          `<tr>
            <td>${inviteStatusPill(i.status)}</td>
            <td>${escapeHtml(i.inviter_username)} → ${escapeHtml(i.invitee_username)}</td>
            <td>${formatDate(i.created_at)}</td>
          </tr>`
        ).join("")
      : `<tr><td colspan="3" class="admin-meta">—</td></tr>`;
    return `<article class="admin-social-card">
      <h3>${escapeHtml(g.project_name)}</h3>
      <p class="admin-card-sub">Propriétaire : <strong>${escapeHtml(g.owner_username || "—")}</strong>
        · ${g.member_count} participant${g.member_count > 1 ? "s" : ""}
        · MAJ ${formatDate(g.updated_at)}</p>
      <div class="admin-social-block">
        <h4>Membres du groupe</h4>
        <table class="admin-mini-table admin-group-members-table">
          <thead><tr><th>Pseudo</th><th>Rôle</th><th>Depuis</th><th></th></tr></thead>
          <tbody>${membersRows}</tbody>
        </table>
        ${addMemberBlock}
      </div>
      <div class="admin-social-block">
        <h4>Invitations projet</h4>
        <table class="admin-mini-table"><thead><tr><th>Statut</th><th>Flux</th><th>Date</th></tr></thead><tbody>${invRows}</tbody></table>
      </div>
      <div class="admin-card-actions">
        <button type="button" class="btn btn-ghost btn-small-inline" data-manage-project="${g.project_id}">Gérer le projet</button>
      </div>
    </article>`;
  }).join("");
}

function renderConversations(data) {
  if (!els.adminChatBody) return;
  if (!data.enabled) {
    if (els.adminChatNotice) {
      els.adminChatNotice.hidden = false;
      els.adminChatNotice.textContent = data.message || "Messagerie 1:1 non migrée.";
    }
    els.adminChatBody.innerHTML = "";
    return;
  }
  if (els.adminChatNotice) els.adminChatNotice.hidden = true;
  const list = data.conversations || [];
  if (list.length === 0) {
    els.adminChatBody.innerHTML =
      '<p class="admin-empty-state">Aucune conversation enregistrée.</p>';
    return;
  }
  els.adminChatBody.innerHTML = list.map((c) => {
    const preview = c.last_body ? escapeHtml(c.last_body) : "<em class=\"admin-meta\">Aucun message</em>";
    const delCount = c.deleted_message_count ?? 0;
    const delNote = delCount > 0 ? ` · ${delCount} supprimé${delCount > 1 ? "s" : ""} (côté user)` : "";
    return `<article class="admin-social-card">
      <h3>${escapeHtml(c.user_a_username)} ↔ ${escapeHtml(c.user_b_username)}</h3>
      <p class="admin-card-sub">${c.message_count} message${c.message_count > 1 ? "s" : ""}${delNote}
        · Dernier : ${formatDate(c.last_at || c.updated_at)}</p>
      <p class="admin-card-line">${preview}</p>
      <div class="admin-card-actions">
        <button type="button" class="btn btn-primary btn-small-inline" data-view-conversation="${c.id}">Voir</button>
        <button type="button" class="btn btn-danger btn-small-inline" data-purge-conversation="${c.id}">Supprimer</button>
      </div>
    </article>`;
  }).join("");
}

function updateOwnerlessProjectsButtons(count) {
  const n = Number(count) || 0;
  if (els.cleanupOwnerlessProjectsBtn) {
    els.cleanupOwnerlessProjectsBtn.hidden = n === 0;
    els.cleanupOwnerlessProjectsBtn.disabled = n === 0;
    els.cleanupOwnerlessProjectsBtn.textContent = n > 0
      ? `Nettoyer les projets sans propriétaire (${n})`
      : "Nettoyer les projets sans propriétaire";
  }
  if (els.cleanupOwnerlessProjectsBtnProjects) {
    els.cleanupOwnerlessProjectsBtnProjects.hidden = n === 0;
    els.cleanupOwnerlessProjectsBtnProjects.disabled = n === 0;
    els.cleanupOwnerlessProjectsBtnProjects.textContent = n > 0
      ? `Nettoyer sans propriétaire (${n})`
      : "Nettoyer sans propriétaire";
  }
}

async function cleanupOwnerlessProjects() {
  const count = countOwnerlessProjects();
  if (!count) {
    alert("Aucun projet sans propriétaire.");
    return;
  }
  if (!confirm(
    `Supprimer définitivement ${count} projet${count > 1 ? "s" : ""} sans propriétaire ?\n\n`
    + "Tous les fichiers (PDF, CSV, polices) et messages associés seront effacés."
  )) {
    return;
  }
  try {
    const data = await apiRequest("admin_cleanup_ownerless_projects", { method: "POST", body: {} });
    alert(`${data.deleted_count ?? 0} projet(s) supprimé(s).`);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
}

function renderStatCard(label, value, hint = "") {
  return `<div class="admin-stat-card">
    <span class="admin-stat-label">${escapeHtml(label)}</span>
    <strong class="admin-stat-value">${escapeHtml(String(value))}</strong>
    ${hint ? `<span class="admin-stat-hint">${escapeHtml(hint)}</span>` : ""}
  </div>`;
}

function renderStoragePanel(data) {
  const s = data.summary || {};
  const h = s.hosting || {};
  const hostingHint = h.mode === "account"
    ? `Compte (${h.quota_source === "config" ? "quota config" : "quota shell"})`
    : h.mode === "server"
      ? "Disque du serveur"
      : `Compte (mesure : ${h.hosting_root || "—"})`;

  if (els.maintStorageSummary) {
    const cards = [
      renderStatCard("Espace utilisé", h.used_label || "—", hostingHint),
      renderStatCard("Espace total", h.total_label || "—", h.total_label ? "Quota / capacité" : "Quota non configuré"),
      renderStatCard("Espace libre", h.free_label || "—", h.free_label ? "Sur votre compte" : "—"),
      renderStatCard("Fichiers Étiq", s.total_label || "—", `${s.file_count ?? 0} fichier(s) dans uploads/`),
      renderStatCard("Orphelins", s.orphan_label || "0 o", `${s.orphan_count ?? 0} à nettoyer`),
    ];
    els.maintStorageSummary.innerHTML = cards.join("");
  }

  const projects = data.projects || [];
  const ownerlessFromTable = projects.filter((p) => p.ownerless || isOwnerlessProject(p)).length;
  const ownerlessCount = Math.max(
    Number(s.ownerless_project_count) || 0,
    ownerlessFromTable,
    countOwnerlessProjects()
  );
  refreshOwnerlessProjectsButtons(ownerlessCount);

  if (els.maintStorageVolumeNote) {
    if (h.setup_hint) {
      els.maintStorageVolumeNote.hidden = false;
      els.maintStorageVolumeNote.textContent =
        `${h.setup_hint} Espace compte mesuré : ${h.used_label || "—"} dans ${h.hosting_root || "?"}. `
        + `Les fichiers Étiq (uploads) : ${s.total_label || "0 o"}.`;
    } else if (h.mode === "account") {
      els.maintStorageVolumeNote.hidden = false;
      els.maintStorageVolumeNote.textContent =
        `Quota compte : ${h.used_label} utilisés, ${h.free_label} libres sur ${h.total_label} au total. `
        + `Mesure du répertoire ${h.hosting_root}. Fichiers Étiq seuls : ${s.total_label || "0 o"}.`;
    } else if (h.mode === "server") {
      els.maintStorageVolumeNote.hidden = false;
      els.maintStorageVolumeNote.textContent =
        `Disque du serveur : ${h.used_label} utilisés, ${h.free_label} libres sur ${h.total_label} au total. `
        + `Fichiers Étiq (uploads) : ${s.total_label || "0 o"}.`;
    } else {
      els.maintStorageVolumeNote.hidden = true;
      els.maintStorageVolumeNote.textContent = "";
    }
  }

  if (!els.maintStorageProjects) return;
  if (!projects.length) {
    els.maintStorageProjects.innerHTML = '<p class="admin-empty-state">Aucun projet.</p>';
    return;
  }

  const rows = projects.map((p) => `
    <tr>
      <td><strong>${escapeHtml(p.project_name)}</strong></td>
      <td>${escapeHtml(p.owner_username || "—")}</td>
      <td>${escapeHtml(p.disk_label)}</td>
      <td>${p.template_count} PDF · ${p.csv_count} CSV · ${p.font_count} pol.</td>
      <td class="admin-maint-actions">
        <button type="button" class="btn btn-ghost btn-small-inline" data-manage-project="${p.project_id}">Gérer</button>
        <button type="button" class="btn btn-danger btn-small-inline" data-delete-project="${p.project_id}">Supprimer</button>
      </td>
    </tr>`).join("");

  els.maintStorageProjects.innerHTML = `
    <table class="admin-mini-table admin-maint-table">
      <thead><tr><th>Projet</th><th>Propriétaire</th><th>Taille</th><th>Fichiers</th><th></th></tr></thead>
      <tbody>${rows}</tbody>
    </table>`;
}

function renderHealthAlerts(health, targetEl = els.maintDashboardAlerts) {
  if (!targetEl) return;
  if (!health) {
    targetEl.innerHTML = "";
    return;
  }
  const issues = health.issues || [];
  const warnings = health.warnings || [];
  if (!issues.length && !warnings.length) {
    const storage = health.storage || {};
    const quotaHint = storage.used_percent != null && storage.total_label
      ? ` · ${storage.used_percent} % du quota`
      : "";
    targetEl.innerHTML = `<p class="admin-health-ok">Système opérationnel${escapeHtml(quotaHint)}</p>`;
    return;
  }
  const parts = [];
  issues.forEach((item) => {
    parts.push(`<p class="admin-health-alert admin-health-error">${escapeHtml(item.message || item.code || "Erreur")}</p>`);
  });
  warnings.forEach((item) => {
    parts.push(`<p class="admin-health-alert admin-health-warn">${escapeHtml(item.message || item.code || "Alerte")}</p>`);
  });
  targetEl.innerHTML = parts.join("");
}

function renderDashboardPanel(dashboard) {
  if (!els.maintDashboardSummary || !dashboard) return;
  renderHealthAlerts(dashboard.health);
  const audit = dashboard.audit || {};
  els.maintDashboardSummary.innerHTML = [
    renderStatCard("Projets actifs", String(dashboard.projects ?? 0), dashboard.ownerless_projects ? `${dashboard.ownerless_projects} sans propriétaire` : ""),
    renderStatCard("Comptes", String(dashboard.users ?? 0), `${dashboard.active_users ?? 0} actif(s)`),
    renderStatCard("Comptes inactifs", String(dashboard.inactive_accounts ?? 0), "selon critère 90 jours"),
    renderStatCard("Stockage Étiq", dashboard.storage_label || "—", "fichiers uploads"),
    renderStatCard("Journal admin", audit.available ? String(audit.total ?? 0) : "—", audit.available ? `${audit.recent_24h ?? 0} entrée(s) / 24 h` : "Table non migrée"),
  ].join("");
  if (els.maintDashboardNote) {
    const health = dashboard.health || {};
    const cliHint = "Tests CLI : php install/run_tests.php · Santé : php install/check_health.php --strict";
    els.maintDashboardNote.textContent = audit.available
      ? `Vue synthèse — ${cliHint}`
      : `Exécutez install/schemas/schema_admin_audit.sql pour le journal. ${cliHint}`;
  }
}

const AUDIT_ACTION_LABELS = {
  user_create: "Création compte",
  user_update: "Modification compte",
  user_delete: "Suppression compte",
  project_create: "Création projet",
  project_delete: "Suppression projet",
  project_owner_change: "Changement propriétaire",
  project_member_add: "Ajout membre",
  project_member_remove: "Retrait membre",
  passwords_import: "Import mots de passe",
  passwords_reset_unknown: "Réinit. mots de passe",
};

function formatAuditDetails(details) {
  if (!details) return "—";
  if (typeof details === "string") return details;
  try {
    return JSON.stringify(details);
  } catch (_) {
    return "—";
  }
}

function renderAuditPanel(data) {
  if (!els.maintAuditList) return;
  if (!data?.available) {
    if (els.maintAuditMeta) els.maintAuditMeta.textContent = "Journal non disponible — migration admin_audit_log requise.";
    els.maintAuditList.innerHTML = '<p class="admin-empty-state">Aucun journal.</p>';
    return;
  }
  const entries = data.entries || [];
  if (els.maintAuditMeta) {
    els.maintAuditMeta.textContent = `${entries.length} entrée(s) affichée(s)`;
  }
  if (!entries.length) {
    els.maintAuditList.innerHTML = '<p class="admin-empty-state">Aucune action enregistrée.</p>';
    return;
  }
  const rows = entries.map((entry) => {
    const action = AUDIT_ACTION_LABELS[entry.action] || entry.action;
    const target = entry.target_type
      ? `${entry.target_type}${entry.target_id != null ? ` #${entry.target_id}` : ""}`
      : "—";
    return `<tr>
      <td>${escapeHtml(formatDate(entry.created_at))}</td>
      <td>${escapeHtml(entry.admin_username || "?")}</td>
      <td>${escapeHtml(action)}</td>
      <td>${escapeHtml(target)}</td>
      <td class="admin-audit-details">${escapeHtml(formatAuditDetails(entry.details))}</td>
      <td>${escapeHtml(entry.ip_address || "—")}</td>
    </tr>`;
  }).join("");
  els.maintAuditList.innerHTML = `
    <table class="admin-mini-table admin-maint-table">
      <thead><tr><th>Date</th><th>Admin</th><th>Action</th><th>Cible</th><th>Détails</th><th>IP</th></tr></thead>
      <tbody>${rows}</tbody>
    </table>`;
}

async function loadAuditLog() {
  const data = await apiRequest("admin_audit_log", { query: { limit: 150 } });
  renderAuditPanel(data);
}

function downloadTextFile(filename, content, mime = "text/csv;charset=utf-8") {
  const blob = new Blob([content], { type: mime });
  const url = URL.createObjectURL(blob);
  const a = document.createElement("a");
  a.href = url;
  a.download = filename;
  a.click();
  URL.revokeObjectURL(url);
}

function renderMessagesSummary(overview) {
  const msg = overview.messages || {};
  const tpl = msg.template_chat || {};
  const leg = msg.legacy_chat || {};
  if (!els.maintMessagesSummary) return;
  els.maintMessagesSummary.innerHTML = [
    renderStatCard("Fils modèles", tpl.enabled ? String(tpl.thread_count ?? 0) : "—", tpl.enabled ? `${tpl.message_count ?? 0} message(s)` : "Non migré"),
    renderStatCard("Messages supprimés", tpl.enabled ? String(tpl.deleted_count ?? 0) : "—"),
    renderStatCard("Conversations 1:1", leg.enabled ? String(leg.conversation_count ?? 0) : "—", leg.enabled ? `${leg.pending_contact_requests ?? 0} demande(s)` : "Non migré"),
  ].join("");
}

function renderTemplateChats(data) {
  if (!els.maintTemplateChats) return;
  if (!data.enabled) {
    els.maintTemplateChats.innerHTML =
      '<p class="admin-empty-state">Table template_chat_messages absente — exécutez install/migrations/migrate_template_chat.php.</p>';
    return;
  }
  const threads = data.threads || [];
  if (!threads.length) {
    els.maintTemplateChats.innerHTML = '<p class="admin-empty-state">Aucune discussion par modèle.</p>';
    return;
  }
  els.maintTemplateChats.innerHTML = threads.map((t) => {
    const preview = t.last_body ? escapeHtml(t.last_body) : "<em class=\"admin-meta\">—</em>";
    return `<article class="admin-social-card">
      <h3>${escapeHtml(t.project_name)} — ${escapeHtml(t.template_name)}</h3>
      <p class="admin-card-sub">${t.active_count} actif(s) / ${t.message_count} total · ${formatDate(t.last_at)}</p>
      <p class="admin-card-line">${preview}</p>
      <div class="admin-card-actions">
        <button type="button" class="btn btn-primary btn-small-inline" data-view-template-chat="${t.project_id}" data-template-id="${t.template_id}">Voir</button>
        <button type="button" class="btn btn-danger btn-small-inline" data-purge-template-chat="${t.project_id}" data-template-id="${t.template_id}">Vider le fil</button>
      </div>
    </article>`;
  }).join("");
}

function renderInactiveUsers(data) {
  inactiveUsersCache = data.users || [];
  const sum = data.summary || {};
  if (els.maintInactiveSummary) {
    els.maintInactiveSummary.textContent =
      `${sum.total ?? 0} compte(s) · ${sum.disabled ?? 0} désactivé(s) · ${sum.never_logged ?? 0} jamais connecté(s) · ${sum.inactive_days ?? 0} inactif(s) depuis ${sum.days ?? 90} j`;
  }
  if (!els.maintInactiveList) return;
  if (!inactiveUsersCache.length) {
    els.maintInactiveList.innerHTML = '<p class="admin-empty-state">Aucun compte inactif pour ce filtre.</p>';
    return;
  }

  const rows = inactiveUsersCache.map((u) => {
    const last = u.last_login_at ? formatDate(u.last_login_at) : "Jamais";
    return `<tr>
      <td><input type="checkbox" class="inactive-user-cb" data-inactive-user="${u.id}" /></td>
      <td><strong>${escapeHtml(u.username)}</strong></td>
      <td>${escapeHtml(u.inactive_label || "")}</td>
      <td>${escapeHtml(last)}</td>
      <td>${u.project_count} projet${u.project_count > 1 ? "s" : ""}</td>
      <td><button type="button" class="btn btn-ghost btn-small-inline" data-edit-user="${u.id}">Modifier</button></td>
    </tr>`;
  }).join("");

  els.maintInactiveList.innerHTML = `
    <table class="admin-mini-table admin-maint-table">
      <thead><tr><th></th><th>Pseudo</th><th>Statut</th><th>Dernière connexion</th><th>Projets</th><th></th></tr></thead>
      <tbody>${rows}</tbody>
    </table>`;
}

function setMaintTab(tab) {
  maintActiveTab = tab;
  document.querySelectorAll(".admin-maint-tab").forEach((btn) => {
    const on = btn.dataset.maintTab === tab;
    btn.classList.toggle("is-active", on);
    btn.setAttribute("aria-selected", on ? "true" : "false");
  });
  const panels = {
    dashboard: els.maintDashboardPanel,
    storage: els.maintStoragePanel,
    projects: els.maintProjectsPanel,
    groups: els.maintGroupsPanel,
    messages: els.maintMessagesPanel,
    inactive: els.maintInactivePanel,
    users: els.maintUsersPanel,
    audit: els.maintAuditPanel,
  };
  Object.entries(panels).forEach(([key, panel]) => {
    if (panel) panel.hidden = key !== tab;
  });
  if (tab === "users") {
    startAdminUsersAutoRefresh();
  } else {
    stopAdminUsersAutoRefresh();
  }
}

function selectedInactiveUserIds() {
  return Array.from(document.querySelectorAll(".inactive-user-cb:checked"))
    .map((el) => Number(el.dataset.inactiveUser))
    .filter((id) => id > 0);
}

async function loadMaintenance() {
  try {
    const data = await apiRequest("admin_maintenance_overview");
    const overview = data.overview || data;
    const dashboard = data.dashboard || null;
    if (els.adminMaintMeta) {
      const st = overview.storage || {};
      const ina = overview.inactive || {};
      const hosting = st.hosting || {};
      const hostingLine = hosting.free_label && hosting.total_label
        ? `${hosting.free_label} libres / ${hosting.total_label}`
        : hosting.used_label
          ? `${hosting.used_label} utilisés`
          : `${st.total_label || "—"} uploads`;
      const dashLine = dashboard
        ? `${dashboard.projects ?? 0} projet(s) · ${dashboard.users ?? 0} compte(s)`
        : "";
      els.adminMaintMeta.textContent = dashLine
        ? `${dashLine} · ${hostingLine} · ${ina.total ?? 0} compte(s) inactif(s)`
        : `${hostingLine} · ${ina.total ?? 0} compte(s) inactif(s)`;
    }

    if (maintActiveTab === "dashboard" && dashboard) {
      renderDashboardPanel(dashboard);
    }

    if (maintActiveTab === "audit") {
      await loadAuditLog();
    }

    if (maintActiveTab === "storage") {
      const storage = await apiRequest("admin_storage");
      renderStoragePanel(storage);
    }

    if (maintActiveTab === "projects") {
      try {
        const storage = await apiRequest("admin_storage");
        storageByProjectId = {};
        (storage.projects || []).forEach((p) => {
          storageByProjectId[p.project_id] = p.disk_label;
        });
        const ownerlessCount = Math.max(
          Number(storage.summary?.ownerless_project_count) || 0,
          (storage.projects || []).filter((p) => p.ownerless || isOwnerlessProject(p)).length,
          countOwnerlessProjects()
        );
        refreshOwnerlessProjectsButtons(ownerlessCount);
      } catch (_) {
        storageByProjectId = {};
        refreshOwnerlessProjectsButtons(countOwnerlessProjects());
      }
      applyFilters();
    }

    if (maintActiveTab === "groups") {
      const groupsData = await apiRequest("admin_project_groups");
      renderProjectGroups(groupsData);
    }

    if (maintActiveTab === "users") {
      await reloadAdminUsersOnly();
    }

    if (maintActiveTab === "messages") {
      renderMessagesSummary(overview);
      const [tplData, chatData] = await Promise.all([
        apiRequest("admin_template_chats"),
        apiRequest("admin_conversations"),
      ]);
      renderTemplateChats(tplData);
      renderConversations(chatData);
    }

    if (maintActiveTab === "inactive") {
      await loadInactiveUsers();
    }
  } catch (err) {
    if (els.adminMaintMeta) els.adminMaintMeta.textContent = err.message;
  }
}

async function loadInactiveUsers() {
  const days = Number(els.inactiveDaysFilter?.value || 90);
  const mode = els.inactiveModeFilter?.value || "all";
  const data = await apiRequest("admin_inactive_users", { query: { days, mode } });
  renderInactiveUsers(data);
}

async function openTemplateChatModal(projectId, templateId) {
  if (!els.conversationModal) return;
  els.conversationMessagesList.innerHTML = "<li class=\"admin-meta\">Chargement…</li>";
  els.conversationModal.hidden = false;
  try {
    const data = await apiRequest("admin_template_chat_messages", {
      query: { project_id: projectId, template_id: templateId },
    });
    const thread = data.thread || {};
    els.conversationModalTitle.textContent =
      `${thread.project_name || "?"} — ${thread.template_name || "modèle"}`;
    const messages = data.messages || [];
    if (!messages.length) {
      els.conversationMessagesList.innerHTML = "<li class=\"admin-meta\">Fil vide.</li>";
      return;
    }
    els.conversationMessagesList.innerHTML = messages.map((m) => {
      const deleted = m.user_deleted
        ? `<span class="admin-status-pill declined">Supprimé</span> `
        : "";
      return `<li class="admin-conv-msg${m.user_deleted ? " admin-conv-msg-deleted" : ""}">
        <strong>${escapeHtml(m.sender_username)}</strong> ${deleted}
        ${escapeHtml(m.body)}
        <time>${formatDate(m.created_at)}</time>
      </li>`;
    }).join("");
  } catch (err) {
    els.conversationMessagesList.innerHTML = `<li class="admin-meta">${escapeHtml(err.message)}</li>`;
  }
}


async function openConversationModal(conversationId) {
  if (!els.conversationModal) return;
  els.conversationMessagesList.innerHTML = "<li class=\"admin-meta\">Chargement…</li>";
  els.conversationModal.hidden = false;
  try {
    const data = await apiRequest("admin_conversation_messages", {
      query: { conversation_id: conversationId },
    });
    const conv = data.conversation || {};
    let title = `${conv.user_a_username || "?"} ↔ ${conv.user_b_username || "?"}`;
    if (conv.hidden_by?.length) {
      title += ` · masquée par ${conv.hidden_by.map((h) => h.username).join(", ")}`;
    }
    els.conversationModalTitle.textContent = title;
    const messages = data.messages || [];
    if (!messages.length) {
      els.conversationMessagesList.innerHTML =
        "<li class=\"admin-meta\">Conversation vide.</li>";
      return;
    }
    els.conversationMessagesList.innerHTML = messages.map((m) => {
      const deleted = m.user_deleted
        ? `<span class="admin-status-pill declined">Supprimé user</span> `
        : "";
      return `<li class="admin-conv-msg${m.user_deleted ? " admin-conv-msg-deleted" : ""}">
        <strong>${escapeHtml(m.sender_username)}</strong> ${deleted}
        ${escapeHtml(m.body)}
        <time>${formatDate(m.created_at)}${m.deleted_at ? " · suppr. " + formatDate(m.deleted_at) : ""}</time>
      </li>`;
    }).join("");
  } catch (err) {
    els.conversationMessagesList.innerHTML =
      `<li class="admin-meta">${escapeHtml(err.message)}</li>`;
  }
}

async function loadAdminData() {
  const [usersData, projectsData] = await Promise.all([
    apiRequest("admin_users"),
    apiRequest("admin_projects"),
  ]);
  allUsers = usersData.users || [];
  allProjects = projectsData.projects || [];
  populateOwnerFilter();
  if (els.createProjectOwner) els.createProjectOwner.innerHTML = ownerOptionsHtml();
  applyFilters();
  refreshOwnerlessProjectsButtons();
  await loadMaintenance();
}

async function updateUserQuick(userId, fields) {
  await apiRequest("admin_update_user", {
    method: "POST",
    body: { user_id: userId, ...fields },
  });
  await loadAdminData();
}

function closeAllModals() {
  els.userModal.hidden = true;
  els.projectModal.hidden = true;
  if (els.conversationModal) els.conversationModal.hidden = true;
  if (els.createProjectModal) els.createProjectModal.hidden = true;
  editingProjectId = null;
}

function openUserModal(user = null, options = {}) {
  const isNew = !user;
  const focusPassword = !!options.focusPassword;
  els.userModal.hidden = false;
  els.userModalError.hidden = true;
  els.userModalTitle.textContent = isNew ? "Nouveau compte" : `Modifier « ${user.username} »`;
  els.userModalId.value = isNew ? "" : String(user.id);
  els.userModalUsername.value = user?.username || "";
  els.userModalDisplayName.value = user?.display_name || "";
  els.userModalPassword.value = options.prefillPassword || "";
  els.userModalActive.checked = isNew ? true : !!user.is_active;
  els.userModalAdmin.checked = isNew ? false : !!user.is_admin;
  els.userModalPassword.required = isNew;
  els.userModalPasswordLabel.textContent = isNew ? "Mot de passe" : "Nouveau mot de passe";
  els.userModalPasswordHint.hidden = isNew;
  els.userModalPasswordHint.textContent = isNew
    ? "Copiez le mot de passe après enregistrement : il ne sera plus affiché."
    : "Laisser vide pour ne pas changer. Un nouveau mot de passe ne sera montré qu'une fois.";
  setUserModalPasswordVisible(isNew || focusPassword);
  const isSelf = !isNew && currentUser && user.id === currentUser.id;
  els.userModalDeleteBtn.hidden = isNew || isSelf;
  els.userModalDeleteBtn.dataset.userId = isNew ? "" : String(user.id);

  if (isNew) {
    els.userActivityPanel.hidden = true;
  } else {
    els.userActivityPanel.hidden = focusPassword;
    if (!focusPassword) loadUserActivity(user.id);
  }

  if (focusPassword || isNew) {
    requestAnimationFrame(() => els.userModalPassword?.focus());
  }
}

async function loadUserActivity(userId) {
  els.userLastLogin.innerHTML = '<p class="admin-meta">Chargement…</p>';
  els.userActiveSessions.innerHTML = "";
  els.userLoginHistory.innerHTML = "";
  els.userActivityNotice.hidden = true;

  try {
    const data = await apiRequest("admin_user_activity", { query: { user_id: userId } });

    if (!data.tracking_enabled) {
      els.userActivityNotice.textContent = data.message || "Migration SQL requise.";
      els.userActivityNotice.hidden = false;
      els.userLastLogin.innerHTML = "";
      els.userActiveSessions.innerHTML = '<li class="admin-file-empty">—</li>';
      els.userLoginHistory.innerHTML = '<li class="admin-file-empty">—</li>';
      return;
    }

    const last = data.last_login;
    if (last) {
      els.userLastLogin.innerHTML = `
        <div class="admin-activity-summary">
          <strong>Dernière connexion</strong> — ${formatDate(last.at)}<br>
          <span class="admin-meta">📱 ${escapeHtml(last.device_label || "—")}</span><br>
          ${locationLine(last)}${mapsLink(last.latitude, last.longitude)}
        </div>`;
    } else {
      els.userLastLogin.innerHTML = '<p class="admin-file-empty">Aucune connexion enregistrée.</p>';
    }

    const sessions = data.active_sessions || [];
    els.userActiveSessions.innerHTML = sessions.length
      ? sessions.map((s) => {
          const current = s.is_current ? ' <span class="admin-pill ok">Session actuelle</span>' : "";
          const revoke = s.is_current
            ? ""
            : `<button type="button" class="btn btn-ghost btn-small-inline" data-revoke-session="${s.id}">Déconnecter</button>`;
          return `<li class="admin-file-row">
            <span class="admin-file-name">📱 ${escapeHtml(s.device_label || "Appareil")}${current}<br>
              ${locationLine(s)}${mapsLink(s.latitude, s.longitude)}<br>
              <span class="admin-meta">Vu ${formatDate(s.last_seen_at || s.created_at)} · expire ${formatDate(s.expires_at)}</span>
            </span>
            <span class="admin-file-actions">${revoke}</span>
          </li>`;
        }).join("")
      : '<li class="admin-file-empty">Aucun appareil connecté.</li>';

    const history = data.login_history || [];
    els.userLoginHistory.innerHTML = history.length
      ? history.map((ev) => `
          <li class="admin-file-row">
            <span class="admin-file-name">
              ${formatDate(ev.created_at)} — 📱 ${escapeHtml(ev.device_label || "—")}<br>
              ${locationLine(ev)}${mapsLink(ev.latitude, ev.longitude)}
            </span>
          </li>`).join("")
      : '<li class="admin-file-empty">Aucun historique.</li>';
  } catch (err) {
    els.userLastLogin.innerHTML = `<p class="login-error">${escapeHtml(err.message)}</p>`;
  }
}

function openCreateProjectModal() {
  els.createProjectModal.hidden = false;
  els.createProjectError.hidden = true;
  els.createProjectName.value = "";
  els.createProjectOwner.innerHTML = ownerOptionsHtml();
}

async function openProjectModal(projectId) {
  const project = allProjects.find((p) => p.id === projectId);
  if (!project) return;

  editingProjectId = projectId;
  els.projectModal.hidden = false;
  els.projectModalError.hidden = true;
  els.projectModalTitle.textContent = project.name;
  els.projectModalSubtitle.textContent = `Projet #${project.id}`;
  els.projectModalId.value = String(projectId);
  els.projectModalName.value = project.name;
  els.projectModalOwner.innerHTML = ownerOptionsHtml(project.owner_user_id ?? "");
  els.projectOpenAppLink.href = "index.html";

  await loadProjectFiles(projectId);
}

async function loadProjectFiles(projectId) {
  const [tpl, csv, fonts] = await Promise.all([
    apiRequest("templates", { projectId }),
    apiRequest("csv_imports", { projectId }),
    apiRequest("fonts", { projectId }),
  ]);

  const templates = tpl.templates || [];
  const csvImports = csv.csv_imports || [];
  const fontList = fonts.fonts || [];

  els.projectCsvList.innerHTML = csvImports.length
    ? csvImports.map((c) => fileRowHtml("csv", c)).join("")
    : '<li class="admin-file-empty">Aucun CSV.</li>';

  els.projectPdfList.innerHTML = templates.length
    ? templates.map((t) => fileRowHtml("template", t)).join("")
    : '<li class="admin-file-empty">Aucun modèle PDF.</li>';

  els.projectFontList.innerHTML = fontList.length
    ? fontList.map((f) => fileRowHtml("font", f)).join("")
    : '<li class="admin-file-empty">Aucune police.</li>';
}

function fileRowHtml(type, item) {
  const url = item.file_url ? escapeHtml(item.file_url) : "";
  const name = escapeHtml(item.original_file_name || item.name);
  const meta = type === "csv" && item.row_count != null
    ? `${item.row_count} ligne(s)`
    : type === "template" && item.calibration?.zones
      ? `${item.calibration.zones.length} zone(s)`
      : "";
  const link = url ? `<a href="${url}" target="_blank" rel="noopener" class="admin-file-link">Télécharger</a>` : "";
  const delAttr = type === "csv"
    ? `data-del-csv="${item.id}"`
    : type === "template"
      ? `data-del-template="${item.id}"`
      : `data-del-font="${item.id}"`;

  return `<li class="admin-file-row">
    <span class="admin-file-name">${name}${meta ? ` <span class="admin-meta">(${meta})</span>` : ""}</span>
    <span class="admin-file-actions">${link}
      <button type="button" class="btn btn-ghost btn-small-inline" ${delAttr}>Supprimer</button>
    </span>
  </li>`;
}

els.adminLoginForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  els.adminLoginError.hidden = true;
  try {
    const data = await apiRequest("login", {
      method: "POST",
      body: {
        username: els.adminUsername.value.trim(),
        password: els.adminPassword.value,
      },
    });
    if (!data.user?.is_admin) {
      await apiRequest("logout", { method: "POST", body: {} });
      throw new Error("Ce compte n'est pas administrateur.");
    }
    els.adminPassword.value = "";
    if (data.csrf_token) setCsrfToken(data.csrf_token);
    showAdminApp(data.user);
    await loadAdminData();
  } catch (err) {
    els.adminLoginError.textContent = err.message;
    els.adminLoginError.hidden = false;
  }
});

els.adminLogoutBtn.addEventListener("click", async () => {
  try {
    await apiRequest("logout", { method: "POST", body: {} });
  } catch (e) {
    console.warn(e);
  }
  currentUser = null;
  showLogin();
});

els.userSearchInput?.addEventListener("input", applyFilters);
els.projectOwnerFilter?.addEventListener("change", applyFilters);

els.createUserBtn?.addEventListener("click", () => openUserModal(null));

els.importPasswordsBtn?.addEventListener("click", () => {
  els.importPasswordsInput?.click();
});

els.importPasswordsInput?.addEventListener("change", async (e) => {
  const file = e.target.files?.[0];
  e.target.value = "";
  if (!file) return;

  let text = "";
  try {
    text = await file.text();
  } catch (err) {
    alert("Impossible de lire le fichier : " + err.message);
    return;
  }

  const entries = parsePasswordImportText(text);
  if (!entries.length) {
    alert("Aucune ligne valide. Format : pseudo,motdepasse (une ligne par compte).");
    return;
  }

  if (!confirm(`Importer ${entries.length} mot(s) de passe ?\n\nCela remplace les mots de passe en base pour ces comptes.`)) {
    return;
  }

  try {
    const data = await apiRequest("admin_import_user_passwords", {
      method: "POST",
      body: { entries },
    });
    const lines = (data.updated || []).map((r) => `${r.username} → ${r.password}`);
    const errLines = (data.errors || []).map((er) => `Ligne ${er.line} (${er.username || "?"}) : ${er.message}`);
    const msg = [
      `${data.updated_count ?? 0} compte(s) mis à jour.`,
      lines.length ? "\n\n" + lines.join("\n") : "",
      errLines.length ? "\n\nErreurs :\n" + errLines.join("\n") : "",
    ].join("");
    alert(msg);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.resetUnknownPasswordsBtn?.addEventListener("click", async () => {
  const neverLogged = allUsers.filter((u) => u.is_active && !u.last_login_at).length;
  if (!neverLogged) {
    alert("Aucun compte actif n'a encore été connecté.");
    return;
  }
  if (!confirm(
    `${neverLogged} compte(s) actif(s) jamais connecté(s).\n\n`
    + "Cette action va les REMPLACER par de nouveaux mots de passe aléatoires.\n"
    + "Les mots de passe seront affichés une seule fois — copiez-les tout de suite.\n\n"
    + "Continuer ?"
  )) {
    return;
  }
  try {
    const data = await apiRequest("admin_reset_unknown_passwords", {
      method: "POST",
      body: { random: true },
    });
    const rows = data.reset || [];
    const msg = rows.length
      ? "Nouveaux mots de passe (copiez-les maintenant) :\n\n" + formatPasswordListForCopy(rows)
      : "Aucun compte à réinitialiser.";
    alert(msg);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.createProjectBtn?.addEventListener("click", openCreateProjectModal);

document.querySelectorAll("[data-user-modal-close]").forEach((el) => {
  el.addEventListener("click", () => { els.userModal.hidden = true; });
});

document.querySelectorAll("[data-project-modal-close]").forEach((el) => {
  el.addEventListener("click", () => {
    els.projectModal.hidden = true;
    editingProjectId = null;
  });
});

document.querySelectorAll("[data-create-project-close]").forEach((el) => {
  el.addEventListener("click", () => { els.createProjectModal.hidden = true; });
});

els.usersTableBody.addEventListener("click", async (e) => {
  const editBtn = e.target.closest("[data-edit-user]");
  const resetPwdBtn = e.target.closest("[data-reset-password]");
  const activeBtn = e.target.closest("[data-toggle-active]");
  const adminBtn = e.target.closest("[data-toggle-admin]");

  if (resetPwdBtn) {
    const user = allUsers.find((u) => u.id === Number(resetPwdBtn.dataset.resetPassword));
    if (user) openUserModal(user, { focusPassword: true, prefillPassword: generateAdminPassword() });
    return;
  }

  if (editBtn) {
    const user = allUsers.find((u) => u.id === Number(editBtn.dataset.editUser));
    if (user) openUserModal(user);
    return;
  }

  try {
    if (activeBtn) {
      await updateUserQuick(Number(activeBtn.dataset.toggleActive), {
        is_active: activeBtn.dataset.active === "1",
      });
    }
    if (adminBtn) {
      await updateUserQuick(Number(adminBtn.dataset.toggleAdmin), {
        is_admin: adminBtn.dataset.admin === "1",
      });
    }
  } catch (err) {
    alert(err.message);
  }
});

els.projectsTableBody.addEventListener("click", async (e) => {
  const btn = e.target.closest("[data-manage-project]");
  if (!btn) return;
  try {
    await openProjectModal(Number(btn.dataset.manageProject));
  } catch (err) {
    alert(err.message);
  }
});

els.adminGroupsBody?.addEventListener("click", async (e) => {
  const manageBtn = e.target.closest("[data-manage-project]");
  if (manageBtn) {
    try {
      await openProjectModal(Number(manageBtn.dataset.manageProject));
    } catch (err) {
      alert(err.message);
    }
    return;
  }

  const addBtn = e.target.closest("[data-add-group-member]");
  if (addBtn) {
    const projectId = Number(addBtn.dataset.projectId);
    const card = addBtn.closest(".admin-social-card");
    const userSelect = card?.querySelector(`[data-add-member-user][data-project-id="${projectId}"]`);
    const roleSelect = card?.querySelector(`[data-add-member-role][data-project-id="${projectId}"]`);
    const userId = Number(userSelect?.value || 0);
    if (!projectId || !userId) {
      alert("Choisissez un compte à ajouter.");
      return;
    }
    try {
      await apiRequest("admin_add_project_member", {
        method: "POST",
        body: {
          project_id: projectId,
          user_id: userId,
          role: roleSelect?.value || "editor",
        },
      });
      await loadMaintenance();
    } catch (err) {
      alert(err.message);
    }
    return;
  }

  const removeBtn = e.target.closest("[data-remove-group-member]");
  if (!removeBtn) return;
  const projectId = Number(removeBtn.dataset.projectId);
  const userId = Number(removeBtn.dataset.userId);
  if (!projectId || !userId) return;
  if (!confirm("Retirer ce membre du projet ?")) return;
  try {
    await apiRequest("admin_remove_project_member", {
      method: "POST",
      body: { project_id: projectId, user_id: userId },
    });
    await loadMaintenance();
  } catch (err) {
    alert(err.message);
  }
});

els.adminChatBody?.addEventListener("click", async (e) => {
  const viewBtn = e.target.closest("[data-view-conversation]");
  if (viewBtn) {
    openConversationModal(Number(viewBtn.dataset.viewConversation));
    return;
  }
  const purgeBtn = e.target.closest("[data-purge-conversation]");
  if (!purgeBtn) return;
  const id = Number(purgeBtn.dataset.purgeConversation);
  if (!id || !confirm("Supprimer définitivement cette conversation 1:1 ?")) return;
  try {
    await apiRequest("admin_purge_conversation", { method: "POST", body: { conversation_id: id } });
    await loadMaintenance();
  } catch (err) {
    alert(err.message);
  }
});

els.maintTemplateChats?.addEventListener("click", async (e) => {
  const viewBtn = e.target.closest("[data-view-template-chat]");
  if (viewBtn) {
    openTemplateChatModal(
      Number(viewBtn.dataset.viewTemplateChat),
      Number(viewBtn.dataset.templateId)
    );
    return;
  }
  const purgeBtn = e.target.closest("[data-purge-template-chat]");
  if (!purgeBtn) return;
  const projectId = Number(purgeBtn.dataset.purgeTemplateChat);
  const templateId = Number(purgeBtn.dataset.templateId);
  if (!projectId || !templateId || !confirm("Vider tous les messages de ce fil modèle ?")) return;
  try {
    await apiRequest("admin_purge_template_chat", {
      method: "POST",
      body: { project_id: projectId, template_id: templateId },
    });
    await loadMaintenance();
  } catch (err) {
    alert(err.message);
  }
});

els.maintStorageProjects?.addEventListener("click", async (e) => {
  const manageBtn = e.target.closest("[data-manage-project]");
  if (manageBtn) {
    try {
      await openProjectModal(Number(manageBtn.dataset.manageProject));
    } catch (err) {
      alert(err.message);
    }
    return;
  }
  const deleteBtn = e.target.closest("[data-delete-project]");
  if (!deleteBtn) return;
  const projectId = Number(deleteBtn.dataset.deleteProject);
  if (!projectId || !confirm("Supprimer ce projet et tous ses fichiers (uploads, messages) ?")) return;
  try {
    await apiRequest("admin_delete_project", { method: "POST", body: { project_id: projectId } });
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

document.querySelectorAll(".admin-maint-tab").forEach((btn) => {
  btn.addEventListener("click", async () => {
    setMaintTab(btn.dataset.maintTab || "storage");
    await loadMaintenance();
  });
});

els.refreshMaintBtn?.addEventListener("click", () => loadMaintenance());
els.refreshAuditBtn?.addEventListener("click", () => loadAuditLog());

els.exportUsersBtn?.addEventListener("click", async () => {
  try {
    const data = await apiRequest("admin_export_users");
    downloadTextFile(data.filename || "utilisateurs.csv", data.csv || "");
  } catch (err) {
    alert(err.message);
  }
});

els.cleanupOwnerlessProjectsBtn?.addEventListener("click", () => cleanupOwnerlessProjects());
els.cleanupOwnerlessProjectsBtnProjects?.addEventListener("click", () => cleanupOwnerlessProjects());

els.cleanupOrphansBtn?.addEventListener("click", async () => {
  if (!confirm("Supprimer les fichiers uploads non référencés en base ?")) return;
  try {
    const data = await apiRequest("admin_storage_cleanup_orphans", { method: "POST", body: {} });
    alert(`${data.deleted_count ?? 0} fichier(s) supprimé(s) — ${data.freed_label || ""} libéré(s).`);
    await loadMaintenance();
  } catch (err) {
    alert(err.message);
  }
});

els.inactiveDaysFilter?.addEventListener("change", () => loadInactiveUsers());
els.inactiveModeFilter?.addEventListener("change", () => loadInactiveUsers());

els.inactiveSelectAllBtn?.addEventListener("click", () => {
  const boxes = document.querySelectorAll(".inactive-user-cb");
  const allChecked = boxes.length > 0 && Array.from(boxes).every((b) => b.checked);
  boxes.forEach((b) => { b.checked = !allChecked; });
});

els.bulkDeactivateBtn?.addEventListener("click", async () => {
  const ids = selectedInactiveUserIds();
  if (!ids.length) {
    alert("Sélectionnez au moins un compte.");
    return;
  }
  if (!confirm(`Désactiver ${ids.length} compte(s) ?`)) return;
  try {
    const data = await apiRequest("admin_bulk_deactivate_users", { method: "POST", body: { user_ids: ids } });
    alert(`${data.updated_count ?? 0} compte(s) désactivé(s).`);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.bulkDeleteInactiveBtn?.addEventListener("click", async () => {
  const ids = selectedInactiveUserIds();
  if (!ids.length) {
    alert("Sélectionnez au moins un compte.");
    return;
  }
  const deleteProjects = confirm(
    `Supprimer ${ids.length} compte(s) inactif(s) ?\n\nOK = supprimer aussi leurs projets.\nAnnuler = garder les projets.`
  );
  if (!confirm("Confirmer la suppression définitive ?")) return;
  try {
    const data = await apiRequest("admin_bulk_delete_users", {
      method: "POST",
      body: { user_ids: ids, delete_projects: deleteProjects },
    });
    alert(`${data.deleted_count ?? 0} compte(s) supprimé(s).`);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.maintInactiveList?.addEventListener("click", (e) => {
  const btn = e.target.closest("[data-edit-user]");
  if (!btn) return;
  const user = inactiveUsersCache.find((u) => u.id === Number(btn.dataset.editUser));
  if (user) openUserModal(user);
});

document.querySelectorAll("[data-conv-modal-close]").forEach((el) => {
  el.addEventListener("click", () => {
    if (els.conversationModal) els.conversationModal.hidden = true;
  });
});

els.userModalPasswordToggle?.addEventListener("click", () => {
  const visible = els.userModalPassword?.type === "password";
  setUserModalPasswordVisible(visible);
  els.userModalPassword?.focus();
});

els.userModalPasswordGenerate?.addEventListener("click", () => {
  if (!els.userModalPassword) return;
  els.userModalPassword.value = generateAdminPassword();
  setUserModalPasswordVisible(true);
  els.userModalPassword.focus();
});

els.userModalForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  els.userModalError.hidden = true;
  const isNew = !els.userModalId.value;
  const body = {
    username: els.userModalUsername.value.trim(),
    display_name: els.userModalDisplayName.value.trim(),
    is_active: els.userModalActive.checked,
    is_admin: els.userModalAdmin.checked,
  };
  const pwd = els.userModalPassword.value;
  if (pwd) body.password = pwd;

  try {
    let savedPwd = pwd;
    if (isNew) {
      if (!pwd) throw new Error("Mot de passe obligatoire pour un nouveau compte.");
      const data = await apiRequest("admin_create_user", { method: "POST", body });
      savedPwd = data.one_time_password || pwd;
    } else {
      const data = await apiRequest("admin_update_user", {
        method: "POST",
        body: { user_id: Number(els.userModalId.value), ...body },
      });
      if (data.one_time_password) savedPwd = data.one_time_password;
    }
    if (savedPwd) {
      const who = body.username || "le compte";
      alert(`Mot de passe enregistré pour « ${who} » :\n\n${savedPwd}\n\nCopiez-le maintenant : il ne pourra plus être affiché.`);
    }
    els.userModal.hidden = true;
    setUserModalPasswordVisible(false);
    await loadAdminData();
  } catch (err) {
    els.userModalError.textContent = err.message;
    els.userModalError.hidden = false;
  }
});

els.userActiveSessions?.addEventListener("click", async (e) => {
  const btn = e.target.closest("[data-revoke-session]");
  if (!btn) return;
  if (!confirm("Déconnecter cet appareil ?")) return;
  try {
    await apiRequest("admin_revoke_session", {
      method: "POST",
      body: { session_id: Number(btn.dataset.revokeSession) },
    });
    const userId = Number(els.userModalId.value);
    if (userId) await loadUserActivity(userId);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.userModalDeleteBtn.addEventListener("click", async () => {
  const userId = Number(els.userModalDeleteBtn.dataset.userId);
  if (!userId) return;
  const deleteProjects = confirm(
    "Supprimer ce compte ?\n\nOK = supprimer aussi tous ses projets.\nAnnuler = garder les projets (non assignés)."
  );
  if (!confirm("Confirmer la suppression définitive du compte ?")) return;

  try {
    await apiRequest("admin_delete_user", {
      method: "POST",
      body: { user_id: userId, delete_projects: deleteProjects },
    });
    els.userModal.hidden = true;
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.createProjectForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  els.createProjectError.hidden = true;
  const ownerVal = els.createProjectOwner.value;
  try {
    await apiRequest("admin_create_project", {
      method: "POST",
      body: {
        name: els.createProjectName.value.trim(),
        owner_user_id: ownerVal === "" ? null : Number(ownerVal),
      },
    });
    els.createProjectModal.hidden = true;
    await loadAdminData();
  } catch (err) {
    els.createProjectError.textContent = err.message;
    els.createProjectError.hidden = false;
  }
});

els.projectModalMetaForm.addEventListener("submit", async (e) => {
  e.preventDefault();
  els.projectModalError.hidden = true;
  const projectId = Number(els.projectModalId.value);
  const ownerVal = els.projectModalOwner.value;
  try {
    const data = await apiRequest("admin_update_project", {
      method: "POST",
      body: {
        project_id: projectId,
        name: els.projectModalName.value.trim(),
        owner_user_id: ownerVal === "" ? null : Number(ownerVal),
      },
    });
    els.projectModalTitle.textContent = data.project.name;
    const updated = allProjects.find((p) => p.id === projectId);
    if (updated) {
      updated.name = data.project.name;
      updated.owner_user_id = data.project.owner_user_id;
      updated.owner_username = data.project.owner_username;
    }
    refreshOwnerlessProjectsButtons(data.ownerless_project_count);
    await loadAdminData();
  } catch (err) {
    els.projectModalError.textContent = err.message;
    els.projectModalError.hidden = false;
  }
});

els.projectModalDeleteBtn.addEventListener("click", async () => {
  const projectId = Number(els.projectModalId.value);
  if (!projectId || !confirm("Supprimer ce projet et tous ses fichiers ?")) return;
  try {
    await apiRequest("admin_delete_project", {
      method: "POST",
      body: { project_id: projectId },
    });
    els.projectModal.hidden = true;
    editingProjectId = null;
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

async function uploadProjectFile(action, file) {
  if (!editingProjectId || !file) return;
  const fd = new FormData();
  fd.append("file", file);
  await apiRequest(action, { method: "POST", projectId: editingProjectId, formData: fd });
  await loadProjectFiles(editingProjectId);
  await loadAdminData();
}

els.projectAddCsvBtn.addEventListener("click", () => els.projectCsvInput.click());
els.projectCsvInput.addEventListener("change", async () => {
  const file = els.projectCsvInput.files?.[0];
  els.projectCsvInput.value = "";
  if (!file) return;
  try {
    await uploadProjectFile("upload_csv", file);
  } catch (err) {
    alert(err.message);
  }
});

els.projectAddPdfBtn.addEventListener("click", () => els.projectPdfInput.click());
els.projectPdfInput.addEventListener("change", async () => {
  const file = els.projectPdfInput.files?.[0];
  els.projectPdfInput.value = "";
  if (!file) return;
  try {
    await uploadProjectFile("upload_template", file);
  } catch (err) {
    alert(err.message);
  }
});

els.projectAddFontBtn.addEventListener("click", () => els.projectFontInput.click());
els.projectFontInput.addEventListener("change", async () => {
  const file = els.projectFontInput.files?.[0];
  els.projectFontInput.value = "";
  if (!file) return;
  try {
    await uploadProjectFile("upload_font", file);
  } catch (err) {
    alert(err.message);
  }
});

els.projectCsvList.addEventListener("click", async (e) => {
  const btn = e.target.closest("[data-del-csv]");
  if (!btn || !editingProjectId) return;
  if (!confirm("Supprimer ce CSV ?")) return;
  try {
    await apiRequest("delete_csv", {
      method: "POST",
      body: { project_id: editingProjectId, csv_id: Number(btn.dataset.delCsv) },
    });
    await loadProjectFiles(editingProjectId);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.projectPdfList.addEventListener("click", async (e) => {
  const btn = e.target.closest("[data-del-template]");
  if (!btn || !editingProjectId) return;
  if (!confirm("Supprimer ce modèle PDF ?")) return;
  try {
    await apiRequest("delete_template", {
      method: "POST",
      body: { project_id: editingProjectId, template_id: Number(btn.dataset.delTemplate) },
    });
    await loadProjectFiles(editingProjectId);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

els.projectFontList.addEventListener("click", async (e) => {
  const btn = e.target.closest("[data-del-font]");
  if (!btn || !editingProjectId) return;
  if (!confirm("Supprimer cette police ?")) return;
  try {
    await apiRequest("delete_font", {
      method: "POST",
      body: { project_id: editingProjectId, font_id: Number(btn.dataset.delFont) },
    });
    await loadProjectFiles(editingProjectId);
    await loadAdminData();
  } catch (err) {
    alert(err.message);
  }
});

function renderTestResults(data) {
  const tests = data.tests || [];
  els.adminTestResults.hidden = false;
  els.adminTestResults.innerHTML = tests.map((t) => {
    const icon = t.status === "pass" ? "✓" : t.status === "skip" ? "○" : "✕";
    const cls = t.status === "pass" ? "pass" : t.status === "skip" ? "skip" : "fail";
    return `<li class="admin-test-item admin-test-${cls}">
      <span class="admin-test-icon" aria-hidden="true">${icon}</span>
      <div class="admin-test-body">
        <strong>${escapeHtml(t.label)}</strong>
        <span class="admin-meta">${escapeHtml(t.message || "")}${t.ms != null ? ` · ${t.ms} ms` : ""}</span>
      </div>
    </li>`;
  }).join("");

  const s = data.summary || {};
  const dur = data.duration_ms != null ? ` · ${data.duration_ms} ms` : "";
  const skipped = s.skipped ? ` · ${s.skipped} ignoré(s)` : "";
  els.adminTestSummary.textContent = data.ok
    ? `${s.passed}/${s.total} réussis${skipped}${dur}`
    : `${s.failed} échec(s) sur ${s.total}${skipped}${dur}`;
  els.adminTestSummary.className = data.ok ? "admin-meta admin-test-ok" : "admin-meta admin-test-fail";

  const skipNote = s.skipped
    ? " Les tests ignorés (○) concernent des fonctionnalités optionnelles non migrées."
    : "";
  els.adminTestStatus.textContent = data.ok
    ? `Tous les tests requis sont passés.${skipNote} Ouvrez index.html pour vérifier l’interface visuellement.`
    : "Certains tests ont échoué — corrigez les points en rouge puis relancez.";
}

els.runSiteTestsBtn?.addEventListener("click", async () => {
  els.runSiteTestsBtn.disabled = true;
  els.adminTestResults.hidden = true;
  els.adminTestStatus.textContent = "Tests en cours…";
  els.adminTestSummary.textContent = "";

  try {
    const data = await apiRequest("admin_site_tests", { method: "POST", body: {} });
    renderTestResults(data);
    if (!data.ok) {
      els.adminTestStatus.textContent =
        "Certains tests ont échoué — voir le détail ci-dessus.";
    }
    await loadAdminData();
  } catch (err) {
    els.adminTestStatus.textContent = err.message;
    els.adminTestSummary.textContent = "Erreur";
    els.adminTestSummary.className = "admin-meta admin-test-fail";
    els.adminTestResults.hidden = true;
  } finally {
    els.runSiteTestsBtn.disabled = false;
  }
});

(async function init() {
  try {
    const status = await apiRequest("auth_status");
    setCsrfToken(status.csrf_token);
    if (status.authenticated && status.user?.is_admin) {
      showAdminApp(status.user);
      await loadAdminData();
      return;
    }
    if (status.authenticated && !status.user?.is_admin) {
      showLogin("Connectez-vous avec un compte administrateur.");
      return;
    }
    showLogin();
  } catch (err) {
    showLogin(err.message);
  }
})();

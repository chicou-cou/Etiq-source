"use strict";

let csrfToken = "";

function escapeHtml(value) {
  return String(value ?? "")
    .replace(/&/g, "&amp;")
    .replace(/</g, "&lt;")
    .replace(/>/g, "&gt;")
    .replace(/"/g, "&quot;")
    .replace(/'/g, "&#39;");
}

function setCsrfToken(token) {
  csrfToken = token ? String(token) : "";
}

function getCsrfToken() {
  return csrfToken;
}

function applyCsrfToFetchOptions(fetchOptions, method) {
  if (method === "GET" || !csrfToken) {
    return fetchOptions;
  }
  if (fetchOptions.body instanceof FormData) {
    fetchOptions.body.append("csrf_token", csrfToken);
    return fetchOptions;
  }
  fetchOptions.headers = {
    ...(fetchOptions.headers || {}),
    "X-CSRF-Token": csrfToken,
  };
  return fetchOptions;
}

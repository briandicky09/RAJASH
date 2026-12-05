import axios from 'axios';

/**
 * REST API Client - Sistem Pengelolaan Keuangan & Piutang UMKM RAJASH
 * Menggunakan Axios dengan interceptor token Bearer (Laravel Sanctum),
 * penanganan sesi berakhir (401), dan ekstraksi validasi Laravel (422 Unprocessable Entity).
 */

const isSameOriginHost =
  typeof window !== 'undefined' &&
  (window.location.hostname.endsWith('.test') ||
    ((window.location.hostname === '127.0.0.1' || window.location.hostname === 'localhost') &&
      !['5173', '5174'].includes(window.location.port)));

const DEFAULT_API_BASE_URL = isSameOriginHost
  ? `${window.location.origin}/api/v1`
  : import.meta.env.VITE_API_BASE_URL || 'http://rajash.test/api/v1';

const AUTH_TOKEN_KEY = 'rajash_auth_token';
const AUTH_USER_KEY = 'rajash_auth_user';
const DATA_MODE_KEY = 'rajash_data_mode'; // 'auto' | 'demo' | 'live'

export function getApiBaseUrl() {
  return DEFAULT_API_BASE_URL.replace(/\/+$/, '');
}

export function getStoredToken() {
  return localStorage.getItem(AUTH_TOKEN_KEY);
}

export function setStoredAuth(token, user) {
  if (token) {
    localStorage.setItem(AUTH_TOKEN_KEY, token);
  }
  if (user) {
    localStorage.setItem(AUTH_USER_KEY, JSON.stringify(user));
  }
}

export function clearStoredAuth() {
  localStorage.removeItem(AUTH_TOKEN_KEY);
  localStorage.removeItem(AUTH_USER_KEY);
}

export function getStoredUser() {
  try {
    const raw = localStorage.getItem(AUTH_USER_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export function getDataModePreference() {
  return localStorage.getItem(DATA_MODE_KEY) || 'auto';
}

export function setDataModePreference(mode) {
  localStorage.setItem(DATA_MODE_KEY, mode);
}

export class ApiError extends Error {
  constructor(message, status, validationErrors = null, isNetworkError = false) {
    super(message);
    this.name = 'ApiError';
    this.status = status;
    this.validationErrors = validationErrors;
    this.isNetworkError = isNetworkError;
  }
}

export const apiClient = axios.create({
  timeout: 25000,
  headers: {
    Accept: 'application/json',
    'Content-Type': 'application/json'
  }
});

apiClient.interceptors.request.use((config) => {
  config.baseURL = getApiBaseUrl();
  const token = getStoredToken();
  if (token) {
    config.headers = config.headers || {};
    config.headers.Authorization = `Bearer ${token}`;
  }
  return config;
});

apiClient.interceptors.response.use(
  (response) => response.data,
  (error) => {
    if (error.response) {
      const { status, data: payload } = error.response;

      if (status === 401) {
        clearStoredAuth();
        window.dispatchEvent(new CustomEvent('rajash:unauthorized'));
        return Promise.reject(
          new ApiError(
            payload?.message || 'Sesi Anda telah berakhir. Silakan masuk kembali.',
            401
          )
        );
      }

      if (status === 422) {
        return Promise.reject(
          new ApiError(
            payload?.message || 'Data yang dimasukkan belum sesuai ketentuan validasi.',
            422,
            payload?.errors || null
          )
        );
      }

      return Promise.reject(
        new ApiError(
          payload?.message || `Terjadi kesalahan pada server (Kode: ${status}).`,
          status
        )
      );
    }

    return Promise.reject(
      new ApiError('Tidak dapat terhubung ke server API backend.', 0, null, true)
    );
  }
);

/**
 * Eksekusi request HTTP ke REST API Laravel via Axios
 * @param {string} endpoint - contoh: '/incomes'
 * @param {{ method?: string, params?: Record<string, any>, body?: any, headers?: Record<string, string> }} options
 */
export async function apiRequest(endpoint, options = {}) {
  const { params, headers = {}, body, method = 'GET', ...restOptions } = options;

  let cleanParams;
  if (params && typeof params === 'object') {
    cleanParams = {};
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== null && value !== '') {
        cleanParams[key] = String(value);
      }
    });
  }

  return apiClient.request({
    url: endpoint.startsWith('/') ? endpoint : `/${endpoint}`,
    method,
    params: cleanParams,
    data: body,
    headers,
    ...restOptions
  });
}

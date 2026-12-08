/**
 * Secure Token Storage Abstraction
 *
 * - Inside Tauri 2 runtime (`__TAURI_INTERNALS__`), delegates storage to Rust OS keyring
 *   IPC commands (`store_auth_token`, `get_auth_token`, `delete_auth_token`).
 * - Outside Tauri (browser dev preview / Vitest tests), holds the token strictly in
 *   volatile process memory (`memoryToken`) — NEVER writes bearer tokens or passwords
 *   into localStorage, sessionStorage, or plaintext disk files.
 */

let memoryToken: string | null = null;

export function isTauriRuntime(): boolean {
  return (
    typeof window !== 'undefined' &&
    Boolean((window as unknown as Record<string, unknown>).__TAURI_INTERNALS__)
  );
}

async function tauriInvoke<T>(command: string, args?: Record<string, unknown>): Promise<T> {
  const { invoke } = await import('@tauri-apps/api/core');
  return invoke<T>(command, args);
}

export const secureTokenStorage = {
  async saveToken(token: string): Promise<void> {
    const clean = token.trim();
    if (!clean) {
      throw new Error('Token tidak boleh kosong.');
    }
    memoryToken = clean;
    if (isTauriRuntime()) {
      await tauriInvoke<void>('store_auth_token', { token: clean });
    }
  },

  async loadToken(): Promise<string | null> {
    if (isTauriRuntime()) {
      const fromKeyring = await tauriInvoke<string | null>('get_auth_token');
      memoryToken = fromKeyring ?? null;
      return memoryToken;
    }
    return memoryToken;
  },

  async clearToken(): Promise<void> {
    memoryToken = null;
    if (isTauriRuntime()) {
      await tauriInvoke<void>('delete_auth_token');
    }
  },

  getStorageBackendLabel(): string {
    return isTauriRuntime() ? 'Tauri OS Keyring (Encrypted)' : 'Volatile Process Memory';
  },
};

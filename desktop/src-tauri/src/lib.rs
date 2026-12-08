mod secure_storage;

#[cfg_attr(mobile, tauri::mobile_entry_point)]
pub fn run() {
    tauri::Builder::default()
        .invoke_handler(tauri::generate_handler![
            secure_storage::store_auth_token,
            secure_storage::get_auth_token,
            secure_storage::delete_auth_token,
        ])
        .run(tauri::generate_context!())
        .expect("error while running NusaPark Control Center Tauri application");
}

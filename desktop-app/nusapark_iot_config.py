import json
import os
import threading
import time
import tkinter as tk
from tkinter import messagebox, scrolledtext, ttk
import urllib.error
import urllib.request

CONFIG_FILE = os.path.join(os.path.dirname(os.path.abspath(__file__)), "iot_config.json")

DEFAULT_CONFIG = {
    "esp32_url": "http://192.168.1.100",
    "poll_interval_sec": 2,
    "base_url": "http://localhost:8000/api",
    "bearer_token": "",
    "device_id": "IOT-ESP32S3-001",
    "device_name": "Gate A ESP32-S3 N16R8",
    "device_type": "ANPR Camera",
    "facility_id": "fac-01",
    "endpoint": "/v1/vehicles",
}


class NusaParkIoTApp:
    def __init__(self, root: tk.Tk) -> None:
        self.root = root
        self.root.title("NusaPark Technician — IoT & ESP32-S3 Monitor")
        self.root.geometry("920x700")
        self.root.minsize(820, 620)
        self.root.configure(bg="#f1f5f9")

        self.config = self.load_config()
        self.polling_active = False
        self.last_gate_state = None
        self.last_magnet_state = None

        self._build_ui()

    def load_config(self) -> dict:
        if os.path.exists(CONFIG_FILE):
            try:
                with open(CONFIG_FILE, "r", encoding="utf-8") as f:
                    return {**DEFAULT_CONFIG, **json.load(f)}
            except Exception:
                pass
        return dict(DEFAULT_CONFIG)

    def save_config(self) -> None:
        data = {
            "esp32_url": self.esp32_url_var.get().strip().rstrip("/"),
            "poll_interval_sec": max(1, int(self.poll_sec_var.get() or 2)),
            "base_url": self.base_url_var.get().strip().rstrip("/"),
            "bearer_token": self.token_var.get().strip(),
            "device_id": self.device_id_var.get().strip(),
            "device_name": self.device_name_var.get().strip(),
            "device_type": self.device_type_var.get().strip(),
            "facility_id": self.facility_id_var.get().strip(),
            "endpoint": self.endpoint_var.get().strip(),
        }
        with open(CONFIG_FILE, "w", encoding="utf-8") as f:
            json.dump(data, f, indent=2)
        self.config = data
        self.set_status("Configuration saved to iot_config.json", "#059669")

    def _build_ui(self) -> None:
        header = tk.Frame(self.root, bg="#0f172a", padx=20, pady=14)
        header.pack(fill="x")
        tk.Label(
            header,
            text="NusaPark Technician — IoT & ESP32-S3 Monitor",
            font=("Segoe UI", 14, "bold"),
            fg="#ffffff",
            bg="#0f172a",
        ).pack(anchor="w")
        tk.Label(
            header,
            text="Live hardware monitoring (ESP32-S3 N16R8), gate control, and Laravel RESTful API configurator.",
            font=("Segoe UI", 9),
            fg="#94a3b8",
            bg="#0f172a",
        ).pack(anchor="w", pady=(2, 0))

        notebook = ttk.Notebook(self.root)
        notebook.pack(fill="both", expand=True, padx=14, pady=12)

        self.tab_monitor = tk.Frame(notebook, bg="#f1f5f9", padx=12, pady=12)
        self.tab_config = tk.Frame(notebook, bg="#f1f5f9", padx=12, pady=12)
        self.tab_tester = tk.Frame(notebook, bg="#f1f5f9", padx=12, pady=12)

        notebook.add(self.tab_monitor, text="  1. ESP32-S3 Live Monitor  ")
        notebook.add(self.tab_config, text="  2. Laravel API Config  ")
        notebook.add(self.tab_tester, text="  3. RESTful API Tester  ")

        self._build_monitor_tab()
        self._build_config_tab()
        self._build_tester_tab()

        self.status_var = tk.StringVar(value="Ready")
        self.status_bar = tk.Label(
            self.root,
            textvariable=self.status_var,
            anchor="w",
            bg="#e2e8f0",
            fg="#334155",
            font=("Segoe UI", 9),
            padx=12,
            pady=6,
        )
        self.status_bar.pack(fill="x", side="bottom")

    # ---------------- TAB 1: ESP32-S3 LIVE MONITOR ----------------
    def _build_monitor_tab(self) -> None:
        top = tk.Frame(self.tab_monitor, bg="#ffffff", bd=1, relief="solid", padx=12, pady=10)
        top.pack(fill="x", pady=(0, 10))

        tk.Label(top, text="ESP32-S3 / Flask Bridge URL:", bg="#ffffff", font=("Segoe UI", 9, "bold")).pack(side="left", padx=(0, 8))
        self.esp32_url_var = tk.StringVar(value=self.config["esp32_url"])
        tk.Entry(top, textvariable=self.esp32_url_var, font=("Consolas", 10), width=30).pack(side="left", padx=(0, 8))

        tk.Label(top, text="Poll (s):", bg="#ffffff", font=("Segoe UI", 9, "bold")).pack(side="left", padx=(4, 4))
        self.poll_sec_var = tk.StringVar(value=str(self.config["poll_interval_sec"]))
        tk.Entry(top, textvariable=self.poll_sec_var, font=("Consolas", 10), width=4).pack(side="left", padx=(0, 10))

        self.btn_poll = tk.Button(
            top,
            text="Start Monitoring",
            command=self.toggle_polling,
            bg="#059669",
            fg="#ffffff",
            font=("Segoe UI", 9, "bold"),
            padx=12,
            pady=5,
            relief="flat",
            cursor="hand2",
        )
        self.btn_poll.pack(side="left", padx=(0, 6))

        tk.Button(
            top,
            text="Fetch Once",
            command=lambda: threading.Thread(target=self.fetch_esp32_status, daemon=True).start(),
            bg="#2563eb",
            fg="#ffffff",
            font=("Segoe UI", 9, "bold"),
            padx=10,
            pady=5,
            relief="flat",
            cursor="hand2",
        ).pack(side="left")

        # Status Cards Grid
        cards = tk.Frame(self.tab_monitor, bg="#f1f5f9")
        cards.pack(fill="x", pady=(0, 10))

        self.card_online = self._make_card(cards, "Device Status", "OFFLINE", 0, 0)
        self.card_gate = self._make_card(cards, "Gate State (GPIO 14)", "-", 0, 1)
        self.card_magnet = self._make_card(cards, "Hall Sensor (GPIO 48)", "-", 0, 2)
        self.card_camera = self._make_card(cards, "Camera OV5640", "-", 0, 3)

        self.card_wifi = self._make_card(cards, "Wi-Fi / RSSI", "-", 1, 0)
        self.card_uptime = self._make_card(cards, "Uptime", "-", 1, 1)
        self.card_heap = self._make_card(cards, "Free Heap", "-", 1, 2)
        self.card_psram = self._make_card(cards, "Free PSRAM", "-", 1, 3)

        for c in range(4):
            cards.columnconfigure(c, weight=1)

        # Gate Control & Camera Capture
        ctrl = tk.Frame(self.tab_monitor, bg="#ffffff", bd=1, relief="solid", padx=12, pady=10)
        ctrl.pack(fill="x", pady=(0, 10))

        tk.Label(ctrl, text="Hardware Controls:", bg="#ffffff", font=("Segoe UI", 9, "bold")).pack(side="left", padx=(0, 12))
        tk.Button(
            ctrl,
            text="OPEN GATE (POST /api/gate/open)",
            command=lambda: threading.Thread(target=self.send_gate_command, args=("open",), daemon=True).start(),
            bg="#16a34a",
            fg="#ffffff",
            font=("Segoe UI", 9, "bold"),
            padx=14,
            pady=6,
            relief="flat",
            cursor="hand2",
        ).pack(side="left", padx=(0, 8))

        tk.Button(
            ctrl,
            text="CLOSE GATE (POST /api/gate/close)",
            command=lambda: threading.Thread(target=self.send_gate_command, args=("close",), daemon=True).start(),
            bg="#dc2626",
            fg="#ffffff",
            font=("Segoe UI", 9, "bold"),
            padx=14,
            pady=6,
            relief="flat",
            cursor="hand2",
        ).pack(side="left", padx=(0, 8))

        tk.Button(
            ctrl,
            text="Test Camera Capture",
            command=lambda: threading.Thread(target=self.test_camera_capture, daemon=True).start(),
            bg="#0f172a",
            fg="#ffffff",
            font=("Segoe UI", 9, "bold"),
            padx=14,
            pady=6,
            relief="flat",
            cursor="hand2",
        ).pack(side="left")

        # Activity Log
        tk.Label(self.tab_monitor, text="Technician Activity Log:", bg="#f1f5f9", font=("Segoe UI", 9, "bold")).pack(anchor="w")
        self.log_text = scrolledtext.ScrolledText(self.tab_monitor, height=11, font=("Consolas", 9), bg="#0f172a", fg="#e2e8f0")
        self.log_text.pack(fill="both", expand=True, pady=(4, 0))
        self.append_log("Monitor initialized. Set ESP32-S3 IP (e.g. http://192.168.1.100) and click Start Monitoring.")

    def _make_card(self, parent: tk.Frame, title: str, value: str, row: int, col: int) -> tk.Label:
        frame = tk.Frame(parent, bg="#ffffff", bd=1, relief="solid", padx=12, pady=10)
        frame.grid(row=row, column=col, sticky="nsew", padx=4, pady=4)
        tk.Label(frame, text=title, bg="#ffffff", fg="#64748b", font=("Segoe UI", 8, "bold")).pack(anchor="w")
        val_lbl = tk.Label(frame, text=value, bg="#ffffff", fg="#0f172a", font=("Segoe UI", 12, "bold"))
        val_lbl.pack(anchor="w", pady=(4, 0))
        return val_lbl

    def append_log(self, msg: str) -> None:
        ts = time.strftime("%H:%M:%S")
        self.log_text.insert("end", f"[{ts}] {msg}\n")
        self.log_text.see("end")

    def toggle_polling(self) -> None:
        if self.polling_active:
            self.polling_active = False
            self.btn_poll.configure(text="Start Monitoring", bg="#059669")
            self.set_status("Monitoring stopped", "#64748b")
        else:
            self.save_config()
            self.polling_active = True
            self.btn_poll.configure(text="Stop Monitoring", bg="#dc2626")
            threading.Thread(target=self._poll_loop, daemon=True).start()

    def _poll_loop(self) -> None:
        while self.polling_active:
            self.fetch_esp32_status()
            sec = max(1, int(self.poll_sec_var.get() or 2))
            for _ in range(sec * 10):
                if not self.polling_active:
                    break
                time.sleep(0.1)

    def fetch_esp32_status(self) -> None:
        url = self.esp32_url_var.get().strip().rstrip("/") + "/api/status"
        try:
            req = urllib.request.Request(url, method="GET", headers={"Accept": "application/json"})
            with urllib.request.urlopen(req, timeout=4) as resp:
                data = json.loads(resp.read().decode("utf-8"))
                self.root.after(0, self._update_monitor_cards, data)
        except Exception as e:
            self.root.after(0, self._set_offline_cards, str(e))

    def _update_monitor_cards(self, data: dict) -> None:
        online = data.get("online", True)
        gate_state = data.get("gate_state", "UNKNOWN")
        magnet = data.get("magnet_detected", False)
        cam_ready = data.get("camera_ready", False)

        self.card_online.configure(text="ONLINE" if online else "OFFLINE", fg="#059669" if online else "#dc2626")
        self.card_gate.configure(text=gate_state, fg="#2563eb" if gate_state in ("OPEN", "OPENING") else "#0f172a")
        self.card_magnet.configure(text="DETECTED" if magnet else "CLEAR", fg="#d97706" if magnet else "#059669")
        self.card_camera.configure(text="READY" if cam_ready else "ERROR", fg="#059669" if cam_ready else "#dc2626")

        ssid = data.get("ssid", "-")
        rssi = data.get("rssi", "-")
        uptime_s = int(data.get("uptime_ms", 0) / 1000)
        heap_kb = int(data.get("free_heap", 0) / 1024)
        psram_kb = int(data.get("free_psram", 0) / 1024)

        self.card_wifi.configure(text=f"{ssid} ({rssi} dBm)")
        self.card_uptime.configure(text=f"{uptime_s} s")
        self.card_heap.configure(text=f"{heap_kb} KB")
        self.card_psram.configure(text=f"{psram_kb} KB")

        if gate_state != self.last_gate_state:
            self.append_log(f"Gate state changed: {self.last_gate_state} -> {gate_state}")
            self.last_gate_state = gate_state
        if magnet != self.last_magnet_state:
            self.append_log(f"Hall sensor (GPIO 48): {'DETECTED' if magnet else 'CLEAR'}")
            self.last_magnet_state = magnet

        self.set_status(f"Connected to {self.esp32_url_var.get().strip()} (HTTP 200)", "#059669")

        token = self.token_var.get().strip()
        if online and token:
            threading.Thread(
                target=self._sync_heartbeat_to_laravel,
                args=(data, uptime_s),
                daemon=True,
            ).start()

    def _sync_heartbeat_to_laravel(self, data: dict, uptime_s: int) -> None:
        base = self.base_url_var.get().strip().rstrip("/")
        token = self.token_var.get().strip()
        if not base or not token:
            return
        esp_ip = self.esp32_url_var.get().strip().replace("http://", "").replace("https://", "").split(":")[0]
        payload = json.dumps({
            "local_ip": data.get("ip") or esp_ip,
            "device_code": self.device_id_var.get().strip(),
            "uptime_seconds": uptime_s,
            "rssi": data.get("rssi"),
            "free_heap": data.get("free_heap"),
            "free_psram": data.get("free_psram"),
            "gate_state": data.get("gate_state"),
            "magnet_detected": data.get("magnet_detected"),
            "camera_ready": data.get("camera_ready"),
        }).encode("utf-8")
        try:
            req = urllib.request.Request(
                base + "/v1/iot/desktop-heartbeat",
                data=payload,
                method="POST",
                headers={
                    "Content-Type": "application/json",
                    "Accept": "application/json",
                    "Authorization": f"Bearer {token}",
                },
            )
            urllib.request.urlopen(req, timeout=4).close()
        except Exception as e:
            self.root.after(0, self.append_log, f"Laravel sync error: {e}")

    def _set_offline_cards(self, err: str) -> None:
        self.card_online.configure(text="OFFLINE", fg="#dc2626")
        self.set_status(f"ESP32-S3 unreachable: {err}", "#dc2626")

    def send_gate_command(self, action: str) -> None:
        url = self.esp32_url_var.get().strip().rstrip("/") + f"/api/gate/{action}"
        try:
            req = urllib.request.Request(url, data=b"{}", method="POST", headers={"Content-Type": "application/json"})
            with urllib.request.urlopen(req, timeout=5) as resp:
                data = json.loads(resp.read().decode("utf-8"))
                self.root.after(0, self.append_log, f"Gate command '{action}' sent -> {data.get('gate_state', 'OK')}")
                self.root.after(0, self._update_monitor_cards, data)
        except Exception as e:
            self.root.after(0, self.append_log, f"Gate command '{action}' failed: {e}")

    def test_camera_capture(self) -> None:
        url = self.esp32_url_var.get().strip().rstrip("/") + "/camera/capture"
        try:
            req = urllib.request.Request(url, method="GET")
            with urllib.request.urlopen(req, timeout=6) as resp:
                img_bytes = resp.read()
                out_path = os.path.join(os.path.dirname(os.path.abspath(__file__)), "last_capture.jpg")
                with open(out_path, "wb") as f:
                    f.write(img_bytes)
                self.root.after(0, self.append_log, f"Camera capture OK ({len(img_bytes)} bytes) saved to last_capture.jpg")
        except Exception as e:
            self.root.after(0, self.append_log, f"Camera capture failed: {e}")

    # ---------------- TAB 2: LARAVEL API CONFIG ----------------
    def _build_config_tab(self) -> None:
        self.base_url_var = tk.StringVar(value=self.config["base_url"])
        self.token_var = tk.StringVar(value=self.config["bearer_token"])
        self.device_id_var = tk.StringVar(value=self.config["device_id"])
        self.device_name_var = tk.StringVar(value=self.config["device_name"])
        self.device_type_var = tk.StringVar(value=self.config["device_type"])
        self.facility_id_var = tk.StringVar(value=self.config["facility_id"])
        self.endpoint_var = tk.StringVar(value=self.config["endpoint"])

        form = tk.Frame(self.tab_config, bg="#ffffff", bd=1, relief="solid", padx=16, pady=16)
        form.pack(fill="both", expand=True)

        fields = [
            ("Laravel API Base URL", self.base_url_var),
            ("Bearer Token", self.token_var),
            ("Device ID / Serial", self.device_id_var),
            ("Device Name", self.device_name_var),
            ("Facility ID", self.facility_id_var),
            ("Default Endpoint", self.endpoint_var),
        ]
        for idx, (label, var) in enumerate(fields):
            tk.Label(form, text=label, bg="#ffffff", fg="#1e293b", font=("Segoe UI", 9, "bold")).grid(
                row=idx, column=0, sticky="w", pady=6, padx=(0, 12)
            )
            tk.Entry(form, textvariable=var, font=("Consolas", 10), width=52).grid(row=idx, column=1, sticky="ew", pady=6)

        row_idx = len(fields)
        tk.Label(form, text="Device Type", bg="#ffffff", fg="#1e293b", font=("Segoe UI", 9, "bold")).grid(
            row=row_idx, column=0, sticky="w", pady=6, padx=(0, 12)
        )
        ttk.Combobox(
            form,
            textvariable=self.device_type_var,
            values=["ANPR Camera", "Boom Gate", "Ultrasonic Sensor", "Payment Kiosk"],
            state="readonly",
            width=49,
        ).grid(row=row_idx, column=1, sticky="ew", pady=6)
        form.columnconfigure(1, weight=1)

        btn_row = tk.Frame(self.tab_config, bg="#f1f5f9", pady=12)
        btn_row.pack(fill="x")
        tk.Button(btn_row, text="Save Config", command=self.save_config, bg="#2563eb", fg="#ffffff", font=("Segoe UI", 9, "bold"), padx=16, pady=8, relief="flat", cursor="hand2").pack(side="left", padx=(0, 8))
        tk.Button(btn_row, text="Login & Fetch Token", command=self.open_login_dialog, bg="#0f172a", fg="#ffffff", font=("Segoe UI", 9, "bold"), padx=16, pady=8, relief="flat", cursor="hand2").pack(side="left", padx=(0, 8))
        tk.Button(btn_row, text="Test /api/user", command=self.test_connection, bg="#059669", fg="#ffffff", font=("Segoe UI", 9, "bold"), padx=16, pady=8, relief="flat", cursor="hand2").pack(side="left")

    # ---------------- TAB 3: RESTFUL API TESTER ----------------
    def _build_tester_tab(self) -> None:
        top = tk.Frame(self.tab_tester, bg="#f1f5f9")
        top.pack(fill="x", pady=(0, 10))

        self.method_var = tk.StringVar(value="GET")
        ttk.Combobox(top, textvariable=self.method_var, values=["GET", "POST", "PUT", "PATCH", "DELETE"], state="readonly", width=10).pack(side="left", padx=(0, 8))

        self.test_path_var = tk.StringVar(value=self.config["endpoint"])
        tk.Entry(top, textvariable=self.test_path_var, font=("Consolas", 10)).pack(side="left", fill="x", expand=True, padx=(0, 8))
        tk.Button(top, text="Send Request", command=self.send_api_request, bg="#2563eb", fg="#ffffff", font=("Segoe UI", 9, "bold"), padx=14, pady=6, relief="flat", cursor="hand2").pack(side="left")

        tk.Label(self.tab_tester, text="JSON Payload (for POST/PUT/PATCH):", bg="#f1f5f9", font=("Segoe UI", 9, "bold")).pack(anchor="w")
        self.payload_text = scrolledtext.ScrolledText(self.tab_tester, height=7, font=("Consolas", 10))
        self.payload_text.pack(fill="x", pady=(4, 10))
        self.payload_text.insert("1.0", '{\n  "plate_number": "B 1234 XYZ",\n  "vehicle_type": "Car"\n}')

        tk.Label(self.tab_tester, text="Response:", bg="#f1f5f9", font=("Segoe UI", 9, "bold")).pack(anchor="w")
        self.response_text = scrolledtext.ScrolledText(self.tab_tester, height=12, font=("Consolas", 10))
        self.response_text.pack(fill="both", expand=True, pady=(4, 0))

    def set_status(self, msg: str, color: str = "#334155") -> None:
        self.status_var.set(msg)
        self.status_bar.configure(fg=color)

    def test_connection(self) -> None:
        self.method_var.set("GET")
        self.test_path_var.set("/user")
        self.send_api_request()

    def open_login_dialog(self) -> None:
        win = tk.Toplevel(self.root)
        win.title("Login to NusaPark API")
        win.geometry("360x200")
        win.configure(bg="#ffffff", padx=16, pady=16)

        email_var = tk.StringVar(value="budi.santoso@nusapark.id")
        pass_var = tk.StringVar(value="password123")

        tk.Label(win, text="Email", bg="#ffffff", font=("Segoe UI", 9, "bold")).pack(anchor="w")
        tk.Entry(win, textvariable=email_var, width=40).pack(fill="x", pady=(2, 10))
        tk.Label(win, text="Password", bg="#ffffff", font=("Segoe UI", 9, "bold")).pack(anchor="w")
        tk.Entry(win, textvariable=pass_var, show="*", width=40).pack(fill="x", pady=(2, 14))

        def do_login() -> None:
            url = self.base_url_var.get().strip().rstrip("/") + "/login"
            body = json.dumps({"email": email_var.get().strip(), "password": pass_var.get()}).encode("utf-8")
            req = urllib.request.Request(url, data=body, method="POST", headers={"Content-Type": "application/json", "Accept": "application/json"})
            try:
                with urllib.request.urlopen(req, timeout=10) as resp:
                    data = json.loads(resp.read().decode("utf-8"))
                    token = data.get("token") or data.get("access_token") or data.get("data", {}).get("token", "")
                    if token:
                        self.token_var.set(token)
                        self.save_config()
                        win.destroy()
                        messagebox.showinfo("Success", "Bearer token fetched and saved!")
                    else:
                        messagebox.showwarning("Notice", f"Login succeeded but no token field found:\n{json.dumps(data, indent=2)}")
            except Exception as e:
                messagebox.showerror("Login Failed", str(e))

        tk.Button(win, text="Login", command=do_login, bg="#2563eb", fg="#ffffff", font=("Segoe UI", 9, "bold"), padx=14, pady=6, relief="flat").pack(anchor="e")

    def send_api_request(self) -> None:
        base = self.base_url_var.get().strip().rstrip("/")
        path = self.test_path_var.get().strip()
        if not path.startswith("/"):
            path = "/" + path
        url = base + path
        method = self.method_var.get().strip().upper()

        headers = {"Accept": "application/json", "Content-Type": "application/json"}
        token = self.token_var.get().strip()
        if token:
            headers["Authorization"] = f"Bearer {token}"

        data = None
        if method in ("POST", "PUT", "PATCH"):
            raw = self.payload_text.get("1.0", "end").strip()
            if raw:
                data = raw.encode("utf-8")

        self.response_text.delete("1.0", "end")
        try:
            req = urllib.request.Request(url, data=data, method=method, headers=headers)
            with urllib.request.urlopen(req, timeout=15) as resp:
                body = resp.read().decode("utf-8")
                try:
                    formatted = json.dumps(json.loads(body), indent=2)
                except Exception:
                    formatted = body
                self.response_text.insert("1.0", formatted)
                self.set_status(f"{method} {url} -> HTTP {resp.status}", "#059669")
        except urllib.error.HTTPError as e:
            err_body = e.read().decode("utf-8", errors="replace")
            self.response_text.insert("1.0", err_body)
            self.set_status(f"{method} {url} -> HTTP {e.code}", "#dc2626")
        except Exception as e:
            self.response_text.insert("1.0", str(e))
            self.set_status(f"Request error: {e}", "#dc2626")


if __name__ == "__main__":
    root = tk.Tk()
    NusaParkIoTApp(root)
    root.mainloop()

import os
import re
import tkinter as tk
from tkinter import messagebox, simpledialog, ttk
import mysql.connector

DB_CONFIG = {
    "host": "localhost",
    "user": "root",
    "password": "",
    "database": "db_vending_machine",
}


def get_db(with_db=True):
    cfg = dict(DB_CONFIG)
    if not with_db:
        cfg.pop("database", None)
    return mysql.connector.connect(**cfg)


def init_db():
    conn_root = get_db(with_db=False)
    cur_root = conn_root.cursor()
    cur_root.execute(f"CREATE DATABASE IF NOT EXISTS {DB_CONFIG['database']}")
    conn_root.commit()
    cur_root.close()
    conn_root.close()

    conn = get_db(with_db=True)
    cur = conn.cursor()

    cur.execute("""
        CREATE TABLE IF NOT EXISTS produk (
            kode VARCHAR(10) PRIMARY KEY,
            nama VARCHAR(50) NOT NULL,
            harga INT NOT NULL,
            stok INT NOT NULL
        )
    """)

    cur.execute("""
        CREATE TABLE IF NOT EXISTS keuangan (
            id INT PRIMARY KEY,
            saldo_admin INT NOT NULL DEFAULT 0,
            saldo_mesin INT NOT NULL DEFAULT 50000,
            pin_admin VARCHAR(10) NOT NULL DEFAULT '1234'
        )
    """)

    cur.execute("""
        CREATE TABLE IF NOT EXISTS transaksi (
            id INT AUTO_INCREMENT PRIMARY KEY,
            kode_produk VARCHAR(10),
            nama_produk VARCHAR(50),
            harga INT,
            uang_bayar INT,
            kembalian INT,
            waktu TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    """)

    cur.execute("SELECT COUNT(*) FROM produk")
    if cur.fetchone()[0] == 0:
        produk_awal = [
            ("A1", "INDOMIE", 4000, 10),
            ("A2", "ONIGIRI", 8000, 8),
            ("A3", "SANDWICH", 10000, 6),
            ("B1", "LAYS", 9000, 7),
            ("B2", "CHEETOS", 7000, 9),
            ("B3", "NABATI", 5000, 12),
            ("C1", "MILO", 6000, 10),
            ("C2", "TEH", 4000, 15),
            ("C3", "AIR", 3000, 20),
        ]
        cur.executemany(
            "INSERT INTO produk (kode, nama, harga, stok) VALUES (%s, %s, %s, %s)",
            produk_awal,
        )

    cur.execute("SELECT COUNT(*) FROM keuangan")
    if cur.fetchone()[0] == 0:
        cur.execute(
            "INSERT INTO keuangan (id, saldo_admin, saldo_mesin, pin_admin) VALUES (1, 0, 50000, '1234')"
        )

    conn.commit()
    cur.close()
    conn.close()


def rp(nominal: int) -> str:
    return f"Rp {int(nominal):,}".replace(",", ".")


class VendingMachineApp:
    def __init__(self, root: tk.Tk):
        self.root = root
        self.root.title("Vending Machine (Python Tkinter + MySQL)")
        self.root.geometry("920x620")
        self.root.configure(bg="#0f172a")

        self.images = {}  # menyimpan referensi PhotoImage agar tidak terhapus garbage collector
        self.base_dir = os.path.dirname(os.path.abspath(__file__))
        self.img_dir = os.path.join(self.base_dir, "img")

        init_db()
        self.build_ui()
        self.refresh_data()

    def cari_file_gambar(self, nama_produk: str):
        if not os.path.isdir(self.img_dir):
            return None
        target = re.sub(r"[^a-z0-9]", "", nama_produk.lower())
        for fname in os.listdir(self.img_dir):
            base, ext = os.path.splitext(fname)
            if ext.lower() == ".png":
                if re.sub(r"[^a-z0-9]", "", base.lower()) == target:
                    return os.path.join(self.img_dir, fname)
        return None

    def load_photo(self, kode: str, nama_produk: str):
        path = self.cari_file_gambar(nama_produk)
        if not path:
            return None
        try:
            img = tk.PhotoImage(file=path)
            # Kecilkan jika gambar terlalu besar
            w, h = img.width(), img.height()
            factor = max(1, max(w // 64, h // 64))
            if factor > 1:
                img = img.subsample(factor, factor)
            self.images[kode] = img
            return img
        except Exception:
            return None

    def build_ui(self):
        main_frame = tk.Frame(self.root, bg="#0f172a", padx=14, pady=14)
        main_frame.pack(fill="both", expand=True)

        # Panel Kiri: Grid Produk & Slot PUSH
        left_frame = tk.Frame(main_frame, bg="#e2e8f0", bd=3, relief="ridge", padx=12, pady=12)
        left_frame.pack(side="left", fill="both", expand=True, padx=(0, 10))

        self.grid_frame = tk.Frame(left_frame, bg="#1e293b", padx=10, pady=10)
        self.grid_frame.pack(fill="both", expand=True)

        self.push_frame = tk.Frame(left_frame, bg="#334155", bd=2, relief="sunken", height=70)
        self.push_frame.pack(fill="x", pady=(10, 0))
        self.push_frame.pack_propagate(False)

        self.lbl_push = tk.Label(
            self.push_frame,
            text="PUSH",
            bg="#334155",
            fg="#e2e8f0",
            font=("Segoe UI", 15, "bold"),
        )
        self.lbl_push.pack(expand=True)

        # Panel Kanan: Layar Status, Form Beli, Tombol Admin
        right_frame = tk.Frame(main_frame, bg="#f8fafc", bd=3, relief="ridge", width=270, padx=12, pady=12)
        right_frame.pack(side="right", fill="y")
        right_frame.pack_propagate(False)

        self.lbl_layar = tk.Label(
            right_frame,
            text="SELAMAT DATANG,\nSILAKAN PILIH PRODUK\nDAN MASUKKAN UANG",
            bg="#064e3b",
            fg="#a7f3d0",
            font=("Consolas", 10, "bold"),
            justify="center",
            pady=14,
            padx=8,
            relief="sunken",
            bd=2,
        )
        self.lbl_layar.pack(fill="x")

        tk.Label(right_frame, text="KODE PRODUK", bg="#f8fafc", fg="#334155", font=("Segoe UI", 9, "bold")).pack(
            anchor="w", pady=(14, 2)
        )
        self.entry_kode = tk.Entry(right_frame, font=("Segoe UI", 11, "bold"))
        self.entry_kode.pack(fill="x")

        tk.Label(right_frame, text="NOMINAL UANG (RP)", bg="#f8fafc", fg="#334155", font=("Segoe UI", 9, "bold")).pack(
            anchor="w", pady=(10, 2)
        )
        self.entry_uang = tk.Entry(right_frame, font=("Segoe UI", 11, "bold"))
        self.entry_uang.pack(fill="x")

        btn_beli = tk.Button(
            right_frame,
            text="BELI",
            bg="#2563eb",
            fg="#ffffff",
            font=("Segoe UI", 11, "bold"),
            command=self.proses_beli,
            pady=6,
        )
        btn_beli.pack(fill="x", pady=(14, 0))

        tk.Frame(right_frame, height=1, bg="#cbd5e1").pack(fill="x", pady=18)

        btn_admin = tk.Button(
            right_frame,
            text="MENU ADMIN (PIN)",
            bg="#334155",
            fg="#ffffff",
            font=("Segoe UI", 9, "bold"),
            command=self.buka_menu_admin,
            pady=6,
        )
        btn_admin.pack(fill="x", side="bottom")

    def set_layar(self, teks: str, mode: str = "normal"):
        if mode == "error":
            self.lbl_layar.config(text=teks, bg="#7f1d1d", fg="#fecaca")
        elif mode == "success":
            self.lbl_layar.config(text=teks, bg="#14532d", fg="#bbf7d0")
        else:
            self.lbl_layar.config(text=teks, bg="#064e3b", fg="#a7f3d0")

    def refresh_data(self):
        for widget in self.grid_frame.winfo_children():
            widget.destroy()

        conn = get_db(with_db=True)
        cur = conn.cursor(dictionary=True)
        cur.execute("SELECT * FROM produk ORDER BY kode ASC")
        produk_list = cur.fetchall()
        cur.close()
        conn.close()

        for idx, p in enumerate(produk_list):
            row = idx // 3
            col = idx % 3

            bg_card = "#fee2e2" if p["stok"] <= 0 else "#ffffff"
            card = tk.Frame(self.grid_frame, bg=bg_card, bd=2, relief="groove", padx=6, pady=6)
            card.grid(row=row, column=col, padx=6, pady=6, sticky="nsew")
            self.grid_frame.grid_columnconfigure(col, weight=1)
            self.grid_frame.grid_rowconfigure(row, weight=1)

            lbl_kode = tk.Label(
                card, text=p["kode"], bg="#0f172a", fg="#ffffff", font=("Segoe UI", 8, "bold"), padx=5
            )
            lbl_kode.pack(anchor="nw")

            photo = self.load_photo(p["kode"], p["nama"])
            if photo:
                lbl_img = tk.Label(card, image=photo, bg=bg_card)
                lbl_img.pack()
            else:
                lbl_img = tk.Label(card, text="[No PNG]", bg=bg_card, fg="#64748b", font=("Segoe UI", 8), height=3)
                lbl_img.pack()

            lbl_nama = tk.Label(card, text=p["nama"], bg=bg_card, fg="#0f172a", font=("Segoe UI", 9, "bold"))
            lbl_nama.pack()

            lbl_harga = tk.Label(card, text=rp(p["harga"]), bg=bg_card, fg="#2563eb", font=("Segoe UI", 9, "bold"))
            lbl_harga.pack()

            teks_stok = "HABIS" if p["stok"] <= 0 else f"Stok: {p['stok']}"
            lbl_stok = tk.Label(card, text=teks_stok, bg=bg_card, fg="#475569", font=("Segoe UI", 8))
            lbl_stok.pack()

            for w in (card, lbl_kode, lbl_img, lbl_nama, lbl_harga, lbl_stok):
                w.bind("<Button-1>", lambda _e, k=p["kode"]: self.pilih_kode(k))

    def pilih_kode(self, kode: str):
        self.entry_kode.delete(0, tk.END)
        self.entry_kode.insert(0, kode)

    def proses_beli(self):
        kode = self.entry_kode.get().strip().upper()
        try:
            uang_bayar = int(self.entry_uang.get().strip())
        except ValueError:
            self.set_layar("NOMINAL UANG\nTIDAK VALID!", "error")
            return

        conn = get_db(with_db=True)
        cur = conn.cursor(dictionary=True)

        cur.execute("SELECT * FROM produk WHERE kode = %s", (kode,))
        item = cur.fetchone()

        cur.execute("SELECT * FROM keuangan WHERE id = 1")
        keuangan = cur.fetchone()

        if not item:
            self.set_layar(f"KODE '{kode}'\nTIDAK DITEMUKAN!", "error")
        elif item["stok"] <= 0:
            self.set_layar(f"DITOLAK! STOK\n{item['nama']} HABIS.", "error")
        elif uang_bayar < item["harga"]:
            kurang = rp(item["harga"] - uang_bayar)
            self.set_layar(f"DITOLAK! UANG KURANG\n{kurang}.", "error")
        else:
            kembalian = uang_bayar - item["harga"]
            if kembalian > keuangan["saldo_mesin"]:
                self.set_layar("DIBATALKAN! KAS\nKEMBALIAN KURANG.", "error")
            else:
                stok_baru = item["stok"] - 1
                saldo_admin_baru = keuangan["saldo_admin"] + item["harga"]
                saldo_mesin_baru = keuangan["saldo_mesin"] + item["harga"] - kembalian

                cur.execute("UPDATE produk SET stok = %s WHERE kode = %s", (stok_baru, kode))
                cur.execute(
                    "UPDATE keuangan SET saldo_admin = %s, saldo_mesin = %s WHERE id = 1",
                    (saldo_admin_baru, saldo_mesin_baru),
                )
                cur.execute(
                    """INSERT INTO transaksi (kode_produk, nama_produk, harga, uang_bayar, kembalian)
                       VALUES (%s, %s, %s, %s, %s)""",
                    (kode, item["nama"], item["harga"], uang_bayar, kembalian),
                )
                conn.commit()

                self.set_layar(
                    f"BERHASIL!\nAMBIL {item['nama']}\nKEMBALI: {rp(kembalian)}",
                    "success",
                )
                self.lbl_push.config(
                    text=f"PUSH  |  KELUAR: {item['nama']}  |  KEMBALI: {rp(kembalian)}",
                    fg="#bbf7d0",
                )
                self.entry_uang.delete(0, tk.END)

        cur.close()
        conn.close()
        self.refresh_data()

    def buka_menu_admin(self):
        conn = get_db(with_db=True)
        cur = conn.cursor(dictionary=True)
        cur.execute("SELECT pin_admin FROM keuangan WHERE id = 1")
        row = cur.fetchone()
        cur.close()
        conn.close()

        pin_benar = str(row["pin_admin"]) if row else "1234"
        pin_input = simpledialog.askstring("Autentikasi Admin", "Masukkan PIN Admin (1234):", show="*")
        if pin_input is None:
            return
        if pin_input.strip() != pin_benar:
            messagebox.showerror("Akses Ditolak", "PIN Admin salah!")
            return

        win = tk.Toplevel(self.root)
        win.title("Menu Admin Vending Machine")
        win.geometry("660x460")

        lbl_info = tk.Label(win, text="", font=("Segoe UI", 10, "bold"), pady=8)
        lbl_info.pack()

        frm_kas = tk.Frame(win, pady=4)
        frm_kas.pack()

        entry_kas = tk.Entry(frm_kas, width=14)
        entry_kas.pack(side="left", padx=4)

        def tambah_kas():
            try:
                nominal = int(entry_kas.get().strip())
                if nominal <= 0:
                    raise ValueError
            except ValueError:
                messagebox.showwarning("Input Salah", "Masukkan nominal kas > 0")
                return
            c = get_db(with_db=True)
            cr = c.cursor()
            cr.execute("UPDATE keuangan SET saldo_mesin = saldo_mesin + %s WHERE id = 1", (nominal,))
            c.commit()
            cr.close()
            c.close()
            entry_kas.delete(0, tk.END)
            muat_admin()

        def tarik_saldo():
            if messagebox.askyesno("Konfirmasi", "Tarik saldo penjualan admin & reset ke Rp 0?"):
                c = get_db(with_db=True)
                cr = c.cursor()
                cr.execute("UPDATE keuangan SET saldo_admin = 0 WHERE id = 1")
                c.commit()
                cr.close()
                c.close()
                muat_admin()

        tk.Button(frm_kas, text="+ Kas Mesin", bg="#16a34a", fg="#fff", command=tambah_kas).pack(side="left", padx=4)
        tk.Button(frm_kas, text="Tarik Saldo Admin", bg="#2563eb", fg="#fff", command=tarik_saldo).pack(
            side="left", padx=4
        )

        # Form Tambah / Update Produk
        frm_prod = tk.Frame(win, pady=8)
        frm_prod.pack()

        tk.Label(frm_prod, text="Kode:").pack(side="left")
        e_kode = tk.Entry(frm_prod, width=6)
        e_kode.pack(side="left", padx=3)

        tk.Label(frm_prod, text="Nama:").pack(side="left")
        e_nama = tk.Entry(frm_prod, width=12)
        e_nama.pack(side="left", padx=3)

        tk.Label(frm_prod, text="Harga:").pack(side="left")
        e_harga = tk.Entry(frm_prod, width=9)
        e_harga.pack(side="left", padx=3)

        tk.Label(frm_prod, text="Stok:").pack(side="left")
        e_stok = tk.Entry(frm_prod, width=6)
        e_stok.pack(side="left", padx=3)

        def simpan_produk():
            kd = e_kode.get().strip().upper()
            nm = e_nama.get().strip().upper()
            try:
                hr = int(e_harga.get().strip())
                st = int(e_stok.get().strip())
                if not kd or not nm or hr < 0 or st < 0:
                    raise ValueError
            except ValueError:
                messagebox.showwarning("Input Salah", "Cek kembali kode, nama, harga, dan stok.")
                return
            c = get_db(with_db=True)
            cr = c.cursor()
            cr.execute(
                """INSERT INTO produk (kode, nama, harga, stok) VALUES (%s, %s, %s, %s)
                   ON DUPLICATE KEY UPDATE nama = VALUES(nama), harga = VALUES(harga), stok = VALUES(stok)""",
                (kd, nm, hr, st),
            )
            c.commit()
            cr.close()
            c.close()
            muat_admin()
            self.refresh_data()

        def hapus_produk_terpilih():
            sel = tree.selection()
            if not sel:
                return
            kd = tree.item(sel[0], "values")[0]
            if messagebox.askyesno("Hapus", f"Hapus produk {kd}?"):
                c = get_db(with_db=True)
                cr = c.cursor()
                cr.execute("DELETE FROM produk WHERE kode = %s", (kd,))
                c.commit()
                cr.close()
                c.close()
                muat_admin()
                self.refresh_data()

        tk.Button(frm_prod, text="Simpan", bg="#16a34a", fg="#fff", command=simpan_produk).pack(side="left", padx=4)
        tk.Button(frm_prod, text="Hapus", bg="#dc2626", fg="#fff", command=hapus_produk_terpilih).pack(
            side="left", padx=4
        )

        tree = ttk.Treeview(win, columns=("kode", "nama", "harga", "stok"), show="headings", height=11)
        for col, title in [("kode", "Kode"), ("nama", "Nama"), ("harga", "Harga"), ("stok", "Stok")]:
            tree.heading(col, text=title)
            tree.column(col, width=130, anchor="center")
        tree.pack(fill="both", expand=True, padx=10, pady=6)

        def on_select(_e):
            sel = tree.selection()
            if sel:
                vals = tree.item(sel[0], "values")
                e_kode.delete(0, tk.END)
                e_kode.insert(0, vals[0])
                e_nama.delete(0, tk.END)
                e_nama.insert(0, vals[1])
                e_harga.delete(0, tk.END)
                e_harga.insert(0, str(vals[2]).replace("Rp ", "").replace(".", ""))
                e_stok.delete(0, tk.END)
                e_stok.insert(0, vals[3])

        tree.bind("<<TreeviewSelect>>", on_select)

        def muat_admin():
            c = get_db(with_db=True)
            cr = c.cursor(dictionary=True)
            cr.execute("SELECT * FROM keuangan WHERE id = 1")
            k = cr.fetchone()
            cr.execute("SELECT * FROM produk ORDER BY kode ASC")
            prods = cr.fetchall()
            cr.close()
            c.close()

            lbl_info.config(
                text=f"Saldo Admin: {rp(k['saldo_admin'])}   |   Kas Kembalian Mesin: {rp(k['saldo_mesin'])}"
            )
            for item_id in tree.get_children():
                tree.delete(item_id)
            for p in prods:
                tree.insert("", "end", values=(p["kode"], p["nama"], rp(p["harga"]), p["stok"]))

        muat_admin()


if __name__ == "__main__":
    root = tk.Tk()
    app = VendingMachineApp(root)
    root.mainloop()
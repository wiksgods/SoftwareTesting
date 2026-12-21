import concurrent.futures
import http.cookiejar
import json
import os
import pathlib
import re
import sqlite3
import statistics
import subprocess
import time
import urllib.error
import urllib.parse
import urllib.request

# Auto-detect repo root whether invoked from scratch lab or evidence/kiem_tra/ inside repo
_HERE = pathlib.Path(__file__).resolve()
REPO = pathlib.Path(os.environ.get("CGV_REPO_ROOT", str(_HERE.parents[2] if (_HERE.parents[1].name == "evidence" or _HERE.parents[1].name == "5_MinhChung") else r"E:\Tester")))
LAB = pathlib.Path(os.environ.get("CGV_LAB_DIR", str(_HERE.parent if (_HERE.parent / "cgv-web").exists() else REPO)))
CGV = LAB / "cgv-web"
DB_FILE = CGV / "database" / "probe_nfr.sqlite"

BASE = "http://127.0.0.1:18081"


def make_opener():
    cj = http.cookiejar.CookieJar()
    return urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cj)), cj


def http_req(opener, method, path, data=None, headers=None, base=BASE):
    url = base + path
    hdrs = {"Connection": "close"}
    hdrs.update(headers or {})
    body = None
    if data is not None:
        if isinstance(data, dict):
            if hdrs.get("Content-Type") == "application/json":
                body = json.dumps(data).encode("utf-8")
            else:
                body = urllib.parse.urlencode(data, doseq=True).encode("utf-8")
                hdrs.setdefault("Content-Type", "application/x-www-form-urlencoded")
        else:
            body = data
    req = urllib.request.Request(url, data=body, headers=hdrs, method=method)
    t0 = time.perf_counter()
    try:
        with opener.open(req, timeout=20) as resp:
            raw = resp.read().decode("utf-8", "replace")
            ms = (time.perf_counter() - t0) * 1000.0
            return resp.status, resp.geturl(), raw, ms
    except urllib.error.HTTPError as e:
        raw = e.read().decode("utf-8", "replace")
        ms = (time.perf_counter() - t0) * 1000.0
        return e.code, e.geturl(), raw, ms


def extract_csrf(html):
    m = re.search(r'<input[^>]*name=["\']_token["\'][^>]*value=["\']([^"\']+)["\']', html)
    if m:
        return m.group(1)
    m = re.search(r'<meta[^>]*name=["\']csrf-token["\'][^>]*content=["\']([^"\']+)["\']', html)
    return m.group(1) if m else ""


def login_customer(identifier, base=BASE):
    opener, cj = make_opener()
    st, url, html, _ = http_req(opener, "GET", "/auth/login", base=base)
    tok = extract_csrf(html)
    assert tok, f"No CSRF token found on /auth/login (status={st})"
    st2, url2, html2, _ = http_req(
        opener,
        "POST",
        "/auth/login",
        {"_token": tok, "identifier": identifier, "password": "cgv2026demo"},
        base=base,
    )
    return opener, tok, st2, url2, html2


def main():
    if DB_FILE.exists():
        DB_FILE.unlink()
    DB_FILE.touch()

    env = os.environ.copy()
    env["APP_ENV"] = "local"
    env["APP_DEBUG"] = "false"
    env["DB_CONNECTION"] = "sqlite"
    env["DB_DATABASE"] = "database/probe_nfr.sqlite"
    env["SESSION_DRIVER"] = "file"
    env["CACHE_STORE"] = "file"
    env["QUEUE_CONNECTION"] = "sync"
    env["MAIL_MAILER"] = "array"
    env["BCRYPT_ROUNDS"] = "4"

    subprocess.run(["php", "artisan", "migrate:fresh", "--seed", "--force"], cwd=CGV, env=env, check=True)

    # Dùng php -S với 4 worker threads/router? Hoặc PHP built-in server với PHP_CLI_SERVER_WORKERS nếu hỗ trợ (Windows dùng single worker nhưng vẫn đo chính xác + concurrent barriers!)
    srv_log = LAB / "php_server.log"
    log_fh = srv_log.open("w", encoding="utf-8")
    srv = subprocess.Popen(
        ["php", "-S", "127.0.0.1:18081", "-t", str(CGV / "public")],
        cwd=CGV,
        env=env,
        stdout=log_fh,
        stderr=subprocess.STDOUT,
    )
    # Process 2 trên port 18082 trỏ cùng SQLite DB để kiểm thử race condition 2 tiến trình thật ở BS-31
    srv2 = subprocess.Popen(
        ["php", "-S", "127.0.0.1:18082", "-t", str(CGV / "public")],
        cwd=CGV,
        env=env,
        stdout=log_fh,
        stderr=subprocess.STDOUT,
    )

    try:
        # Chờ cả 2 server sẵn sàng
        for port in (18081, 18082):
            for _ in range(40):
                try:
                    op, _ = make_opener()
                    with urllib.request.urlopen(f"http://127.0.0.1:{port}/auth/login", timeout=5) as r:
                        if r.status == 200:
                            break
                except Exception:
                    time.sleep(0.25)

        results = {}

        # === BS-28 (NFR-01): Đo 10 lượt /, /movie/PH01, /booking/SC-101/seats, /movie/PH01?partial=1 ===
        op_perf, _, st_login, url_login, _ = login_customer("0909123456")
        assert st_login == 200 and not url_login.endswith("/auth/login"), f"Login failed: {st_login} {url_login}"

        # Warm-up 1 lượt
        http_req(op_perf, "GET", "/")

        targets = [
            ("GET /", "GET", "/", {}),
            ("GET /movie/PH01", "GET", "/movie/PH01", {}),
            ("GET /booking/SC-101/seats", "GET", "/booking/SC-101/seats", {}),
            ("GET /movie/PH01?partial=1", "GET", "/movie/PH01?partial=1", {"Accept": "application/json"}),
        ]
        perf_summary = {}
        for label, method, path, hdrs in targets:
            timings = []
            statuses = []
            for _ in range(10):
                st, u, body, ms = http_req(op_perf, method, path, headers=hdrs)
                timings.append(round(ms, 2))
                statuses.append(st)
                if "partial=1" in path:
                    data = json.loads(body)
                    assert data.get("ok") is True
            perf_summary[label] = {
                "statuses": sorted(set(statuses)),
                "runs_ms": timings,
                "min_ms": round(min(timings), 2),
                "avg_ms": round(statistics.mean(timings), 2),
                "max_ms": round(max(timings), 2),
            }
        nfr01_ok = (
            all(s == 200 for info in perf_summary.values() for s in info["statuses"])
            and perf_summary["GET /"]["max_ms"] <= 2000
            and perf_summary["GET /movie/PH01"]["max_ms"] <= 2000
            and perf_summary["GET /booking/SC-101/seats"]["max_ms"] <= 2000
            and perf_summary["GET /movie/PH01?partial=1"]["max_ms"] <= 500
        )
        results["BS-28"] = {"pass": nfr01_ok, "metrics": perf_summary}

        # === BS-29 (NFR-02): Live CSRF & Secrets Audit ===
        op_anon, _ = make_opener()
        st_csrf, _, body_csrf, _ = http_req(
            op_anon,
            "POST",
            "/auth/login",
            data={"identifier": "0909123456", "password": "cgv2026demo"},
            headers={"Accept": "application/json"},
        )
        tracked = subprocess.check_output(["git", "-C", str(REPO), "ls-files"], text=True).splitlines()
        env_tracked = [f for f in tracked if f == ".env" or f.endswith("/.env")]
        secret_hits = []
        pat = re.compile(r"ghp_[A-Za-z0-9_]{20,}|github_pat_[A-Za-z0-9_]{20,}|sk-[A-Za-z0-9]{20,}")
        for rel in tracked:
            p = REPO / rel
            if p.is_file() and p.suffix.lower() in {".php", ".js", ".ts", ".json", ".yml", ".yaml", ".md", ".txt", ".env", ".example", ".bat"}:
                txt = p.read_text(encoding="utf-8", errors="ignore")
                if pat.search(txt):
                    secret_hits.append(rel)
        results["BS-29-LIVE"] = {
            "csrf_missing_token_http": st_csrf,
            "csrf_message": json.loads(body_csrf).get("message") if body_csrf.startswith("{") else body_csrf[:120],
            "env_files_tracked_in_git": env_tracked,
            "real_secret_pattern_hits": secret_hits,
            "pass": (st_csrf == 419 and len(env_tracked) == 0 and len(secret_hits) == 0),
        }

        # === BS-30 (NFR-03): Live HTML seat symbols + aria-label audit ===
        # Hold D1 temporarily via op_kh2 trên server 2 (18082) rồi giải phóng trước BS-31
        BASE2 = "http://127.0.0.1:18082"
        op_kh2, _, _, _, _ = login_customer("0912888999", base=BASE2)
        st_s2, _, html_s2, _ = http_req(op_kh2, "GET", "/booking/SC-101/seats", base=BASE2)
        tok_s2 = extract_csrf(html_s2)
        http_req(
            op_kh2,
            "POST",
            "/booking/SC-101/hold",
            data={"seats": ["D1"], "combo_quantities": {}},
            headers={"Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": tok_s2},
            base=BASE2,
        )
        st_s1, _, html_s1, _ = http_req(op_perf, "GET", "/booking/SC-101/seats")
        results["BS-30-LIVE"] = {
            "http": st_s1,
            "has_aria_avail_A1": 'aria-label="Ghế A1 (Thường)"' in html_s1,
            "has_aria_held_D1_symbol": 'aria-label="Ghế D1 đang được giữ tạm"' in html_s1 and "◷" in html_s1,
            "has_aria_maint_E3_symbol": 'aria-label="Ghế E3 đang bảo trì"' in html_s1 and "⊘" in html_s1,
            "has_aria_sold_D4_symbol": 'aria-label="Ghế D4 đã bán"' in html_s1 and "×" in html_s1,
            "has_legend_symbols": all(sym in html_s1 for sym in ["◷", "⊘", "×", "Đang giữ", "Bảo trì", "Đã bán"]),
        }
        results["BS-30-LIVE"]["pass"] = (
            st_s1 == 200
            and results["BS-30-LIVE"]["has_aria_avail_A1"]
            and results["BS-30-LIVE"]["has_aria_held_D1_symbol"]
            and results["BS-30-LIVE"]["has_aria_maint_E3_symbol"]
            and results["BS-30-LIVE"]["has_aria_sold_D4_symbol"]
            and results["BS-30-LIVE"]["has_legend_symbols"]
        )
        # Giải phóng D1 để BS-31 bắt đầu sạch
        http_req(
            op_kh2,
            "POST",
            "/booking/SC-101/release",
            data={},
            headers={"Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": tok_s2},
            base=BASE2,
        )

        # === BS-31 (NFR-04): Hai tài khoản (KH01->18081, KH02->18082), hai phiên giữ đồng thời SC-101 ghế A1 + thanh toán giả lập ===
        _, _, h1, _ = http_req(op_perf, "GET", "/booking/SC-101/seats", base=BASE)
        t1 = extract_csrf(h1)
        _, _, h2, _ = http_req(op_kh2, "GET", "/booking/SC-101/seats", base=BASE2)
        t2 = extract_csrf(h2)

        import threading
        barrier = threading.Barrier(2)

        def race_hold(opener, csrf_tok, tag, base_url):
            barrier.wait(timeout=10)
            st, u, body, ms = http_req(
                opener,
                "POST",
                "/booking/SC-101/hold",
                data={"seats": ["A1"], "combo_quantities": {}},
                headers={"Content-Type": "application/json", "Accept": "application/json", "X-CSRF-TOKEN": csrf_tok},
                base=base_url,
            )
            return tag, st, body, round(ms, 2)

        with concurrent.futures.ThreadPoolExecutor(max_workers=2) as ex:
            f1 = ex.submit(race_hold, op_perf, t1, "KH01", BASE)
            f2 = ex.submit(race_hold, op_kh2, t2, "KH02", BASE2)
            r1 = f1.result()
            r2 = f2.result()

        winners = [r for r in (r1, r2) if r[1] == 200]
        losers = [r for r in (r1, r2) if r[1] in (409, 422, 500)]
        # Hoàn tất thanh toán giả lập cho phiên thắng cuộc
        paid_status = None
        if len(winners) == 1:
            win_tag = winners[0][0]
            win_op = op_perf if win_tag == "KH01" else op_kh2
            win_tok = t1 if win_tag == "KH01" else t2
            win_base = BASE if win_tag == "KH01" else BASE2
            st_pay, u_pay, _, _ = http_req(
                win_op,
                "POST",
                "/booking/SC-101/complete",
                data={"_token": win_tok, "seats": "A1", "payment_method": "MoMo / ZaloPay", "demo_simulate": "1", "from_payment_page": "1"},
                base=win_base,
            )
            paid_status = (st_pay, u_pay)

        conn = sqlite3.connect(DB_FILE)
        ve_row = conn.execute("SELECT ma_ve, ma_don, trang_thai FROM ve WHERE ma_ve='SC-101-A1'").fetchone()
        orders_a1 = conn.execute("SELECT ma_don, ma_kh, trang_thai, ghe_tom_tat FROM don_hang WHERE ma_suat='SC-101' AND ghe_tom_tat LIKE '%A1%'").fetchall()
        conn.close()

        results["BS-31"] = {
            "concurrent_holds": [
                {"actor": r[0], "http": r[1], "body": json.loads(r[2]).get("message") if r[2].startswith("{") else r[2][:160], "ms": r[3]}
                for r in (r1, r2)
            ],
            "winners_count": len(winners),
            "conflicts_count": len(losers),
            "payment_completion": paid_status,
            "db_ve_SC101_A1": ve_row,
            "db_don_hang_A1": orders_a1,
            "pass": (len(winners) == 1 and len(losers) == 1 and ve_row is not None and ve_row[2] == "Đã bán" and len(orders_a1) == 1),
        }

        out_path = LAB / "nfr_live_probe.json"
        out_path.write_text(json.dumps(results, indent=2, ensure_ascii=False), encoding="utf-8")
        print(json.dumps(results, indent=2, ensure_ascii=False))
    finally:
        for p in (srv, srv2):
            p.terminate()
            try:
                p.wait(timeout=5)
            except Exception:
                p.kill()
        log_fh.close()


if __name__ == "__main__":
    main()

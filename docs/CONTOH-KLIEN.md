# Contoh Klien

Semua contoh memanggil dari **server**. Jangan pernah menaruh token di JavaScript peramban.

## curl

```bash
BASE="https://perpus.contoh.ac.id/index.php?p=api"
TOKEN="isi_token_64_heksa"

curl -s -H "Authorization: Bearer $TOKEN" -H "X-KCL-Token: $TOKEN" "$BASE/kcl/ping"
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/kcl/tanggungan/2120203874201011"
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/kcl/kunjungan&dari=2026-11-01&sampai=2026-11-30&per_halaman=500"
curl -s -H "Authorization: Bearer $TOKEN" "$BASE/kcl/statistik/sirkulasi&dari=2026-01-01&sampai=2026-12-31&grup=bulan"
```

Perhatikan parameter disambung dengan `&`, karena `?` sudah dipakai `p=api/…`.

## PHP (tanpa kerangka)

```php
function slims(string $rute, array $param = []): array
{
    $url = 'https://perpus.contoh.ac.id/index.php?' . http_build_query(['p' => 'api/' . $rute] + $param);
    $token = getenv('SLIMS_TOKEN');
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer $token", "X-KCL-Token: $token", 'Accept: application/json'],
    ]);
    $isi = curl_exec($ch);
    $kode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $json = json_decode((string) $isi, true);
    if ($kode !== 200) {
        throw new RuntimeException("SLiMS $kode: " . ($json['galat']['pesan'] ?? 'tanpa pesan'));
    }

    return $json;
}

$t = slims('kcl/tanggungan/2120203874201011')['data'];
echo $t['bebas'] ? 'Bebas pustaka' : "Masih {$t['jml_pinjam_aktif']} pinjaman, denda {$t['saldo_denda']}";
```

## Laravel (HTTP client)

```php
use Illuminate\Support\Facades\Http;

$token = config('services.slims.token');

$jawab = Http::timeout(20)
    ->withToken($token)
    ->withHeaders(['X-KCL-Token' => $token])
    ->retry(2, 200, throw: false)
    ->get(config('services.slims.base_url') . '/index.php', [
        'p' => 'api/kcl/anggota',
        'berubah_sejak' => now()->subDay()->toDateString(),
        'per_halaman' => 500,
    ]);

$jawab->throw();
$anggota = $jawab->json('data');
```

## Python (requests) — mengambil semua halaman

```python
import os, time, requests

BASE = "https://perpus.contoh.ac.id/index.php"
TOKEN = os.environ["SLIMS_TOKEN"]
HEAD = {"Authorization": f"Bearer {TOKEN}", "X-KCL-Token": TOKEN}

def semua(rute, **param):
    halaman = 1
    while True:
        r = requests.get(BASE, params={"p": f"api/{rute}", "halaman": halaman, "per_halaman": 500, **param},
                         headers=HEAD, timeout=20)
        if r.status_code == 429:
            time.sleep(30); continue
        r.raise_for_status()
        isi = r.json()
        yield from isi["data"]
        if halaman >= isi["meta"]["halaman_terakhir"]:
            break
        halaman += 1
        time.sleep(0.2)

for p in semua("kcl/pinjaman"):
    print(p["member_id"], p["item_code"], p["due_date"])
```

## Node.js (18+, `fetch` bawaan)

```js
const BASE = 'https://perpus.contoh.ac.id/index.php';
const TOKEN = process.env.SLIMS_TOKEN;

async function slims(rute, param = {}) {
  const url = new URL(BASE);
  url.search = new URLSearchParams({ p: `api/${rute}`, ...param });
  const r = await fetch(url, {
    headers: { Authorization: `Bearer ${TOKEN}`, 'X-KCL-Token': TOKEN },
    signal: AbortSignal.timeout(20000),
  });
  const isi = await r.json();
  if (!r.ok) throw new Error(`SLiMS ${r.status}: ${isi?.galat?.pesan ?? ''}`);
  return isi;
}

const { data } = await slims('kcl/item/B00001');
console.log(data.ditemukan ? `${data.judul} — ${data.status}` : 'Eksemplar tidak ditemukan');
```

## Pola yang disarankan

- **Cek versi sekali** saat aplikasi mulai: `kcl/ping` → `versi_plugin`; matikan fitur yang rutenya belum ada.
- **Sinkron bertahap**: simpan `waktu_server` dari `kcl/ping` sebelum menarik, lalu kirim sebagai `berubah_sejak`
  pada tarikan berikutnya (zona waktu SLiMS, bukan zona aplikasi Anda).
- **Bebas pustaka** (wisuda, yudisium, mutasi pegawai): panggil `kcl/tanggungan/{member_id}` saat itu juga,
  jangan memakai salinan lama; perlakukan SLiMS yang tidak terjangkau sebagai **belum terverifikasi**, bukan bebas.

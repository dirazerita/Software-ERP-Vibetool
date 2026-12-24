# Menyambungkan mesin, sensor, RFID, dan timbangan

Alat apa pun yang bisa mengirim HTTPS dapat disambungkan. Daftarkan alatnya di **Manufaktur > Alat tersambung**, lalu salin alamat dan kuncinya.

`POST /api/alat` dengan kepala `Authorization: Bearer KUNCI_ALAT` dan isi JSON. Batasnya 240 kiriman per menit untuk tiap alat.

| Isi | Untuk |
| --- | --- |
| `{"data":{"suhu":71.5,"getaran":2.1}}` | Sensor. Nama ukuran bebas; batas aman diatur di alatnya |
| `{"data":{"status":"jalan"}}` atau `"henti"` | Mesin. Lama berhenti masuk ke waktu henti pekerjaan yang sedang berjalan |
| `{"data":{"hitung":1}}` | Penghitung hasil. Kirim tambahan sejak kiriman terakhir, bukan jumlah total |
| `{"epc":["E28011700000020F6A8B1C2D"]}` | Pembaca RFID |
| `{"berat":12.4,"satuan":"kg","stabil":true}` atau `{"baris":"ST,GS,+0012.40kg"}` | Timbangan |

Yang perlu diketahui:

- Pembaca RFID cara **Gerbang** membuat draf pemindahan stok. Stok baru berubah setelah petugas memproses drafnya.
- Timbangan USB atau serial bisa juga dibaca langsung dari komputer lewat **Persediaan > Timbang** di Chrome atau Edge, dengan kecepatan 9600.
- Bacaan sensor disimpan 90 hari.
- Mesin yang hanya berbicara Modbus, OPC UA, atau MQTT perlu perantara kecil (misalnya ESP32, Raspberry Pi, atau Node-RED) yang meneruskan datanya ke alamat di atas.

## Contoh ESP32 (Arduino)

```cpp
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <HTTPClient.h>

void kirim(float suhu, int hasil) {
  WiFiClientSecure jaringan;
  jaringan.setCACert(SERTIFIKAT_AKAR); // sertifikat akar situs ERP Anda
  HTTPClient http;
  http.begin(jaringan, "https://erp.perusahaan-anda.co.id/api/alat");
  http.addHeader("Authorization", String("Bearer ") + KUNCI_ALAT);
  http.addHeader("Content-Type", "application/json");
  http.POST("{\"data\":{\"status\":\"jalan\",\"suhu\":" + String(suhu, 1) + ",\"hitung\":" + String(hasil) + "}}");
  http.end();
}
```

## Contoh Raspberry Pi yang meneruskan timbangan serial

```python
import requests, serial

timbangan = serial.Serial("/dev/ttyUSB0", 9600, timeout=1)
while True:
    baris = timbangan.readline().decode("ascii", "ignore").strip()
    if baris:
        requests.post(ALAMAT, json={"baris": baris}, headers={"Authorization": f"Bearer {KUNCI_ALAT}"}, timeout=5)
```

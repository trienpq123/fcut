# Worker detect

`detect.py` là detector MVP cho Free Fire. Script đọc video theo mẫu frame, OCR kill feed ở hai vùng tương đối (góc phải phía trên và vùng giữa-phía dưới cho layout 16:9), dò thêm damage đỏ và transient âm thanh, rồi chỉ xác nhận event khi ít nhất 2/3 tín hiệu cùng thời gian. Script không suy ra 1v4, thắng round hay cắt/render video.

## Nguồn rule và phạm vi

Rule sản phẩm được đối chiếu từ `Tong-Hop-Gon-Gang-Final.xlsx` (sheet `Tong Hop Gon Gang`, dòng 4 và 8–12) và `Phan-Tich-10-Video-Hot-Rule-Chuan.xlsx` (sheet `Rule Detect Chuan`). Hai workbook là nguồn rule đầu vào, không phải bằng chứng detector đã đạt độ chính xác; các claim thực nghiệm trong đó cần chủ dự án kiểm chứng trên VOD thật.

Phạm vi detector hiện tại:

- OCR nhận `Headshot`, `Double`, `Triple`, `Quadra`; OCR xác nhận qua ba frame lân cận quanh candidate.
- Damage đỏ chỉ được tính là tín hiệu khi OCR chữ số trên mask đỏ đọc được giá trị từ 100 trở lên; tỷ lệ pixel đỏ chỉ là proxy tham khảo và không tính vào 2/3.
- Audio chỉ ghi transient năng lượng PCM làm proxy; vì chưa có classifier tiếng headshot, proxy này không tính vào 2/3. Video không tiếng hoặc FFmpeg không đọc được audio sẽ ghi `audio_available: false`.
- Tọa độ crop dùng tỷ lệ theo chiều rộng/cao, không dùng pixel cứng; `--layout auto` quét profile `top-right` và `lower-center`, có thể chọn một profile để khảo sát layout. Video landscape 1920×1080 đã phù hợp trực tiếp, còn layout khác vẫn cần chủ dự án xác nhận trước khi coi là đạt rule.
- `status: "confirmed"` chỉ khi có ít nhất 2 tín hiệu đã xác minh (hiện thực tế là OCR + damage-number OCR); `status: "uncertain"` vẫn được giữ để người dùng biết candidate chưa đủ bằng chứng, không được xem là kill đã xác nhận.
- Không có tín hiệu đủ mạnh thì không tự thêm event; không có UI Cắt Tay trong task này nên không tự bịa fallback đó.

## Chạy bằng Docker Compose (khuyến nghị)

Không cần cài Python hoặc Tesseract trên máy host. Chạy các lệnh từ thư mục gốc của workspace:

1. Tạo `.env` gốc chỉ khi file chưa tồn tại; lệnh này không ghi đè `.env` hiện có:

   ```sh
   if [ ! -f .env ]; then cp .env.example .env; fi
   ```

   Nếu vừa tạo file, đổi các mật khẩu mẫu trong `.env` trước khi dùng Compose. Không commit `.env`.

2. Build image worker (cần build lại khi `requirements-detect.txt` hoặc `Dockerfile.worker` đổi):

   ```sh
   docker compose build worker
   ```

3. Đặt VOD cần xử lý vào thư mục `uploads/` của workspace, ví dụ `uploads/free-fire.mp4`, rồi chạy:

   ```sh
   docker compose run --rm worker python worker/detect.py uploads/free-fire.mp4
   ```

   Kết quả JSON được ghi trên stdout; lỗi được ghi trên stderr và có mã thoát khác 0.

Compose mount `./worker` vào `/opt/fcut/worker` và `./uploads` vào `/opt/fcut/uploads` trong container. Worker nhìn thấy source và VOD của workspace, còn `--rm` dọn container tạm sau mỗi lần chạy; video không được đưa vào Git. Nếu chỉ sửa `detect.py`, source mount đã cập nhật nên có thể chạy lại; nếu sửa dependency thì build lại image.

## Phụ thuộc trong image

- Image dùng Python 3.11 (theo `Dockerfile.worker`).
- Python packages: `opencv-python-headless`, `pytesseract`, `numpy` trong `requirements-detect.txt`.
- Công cụ hệ thống trong image: Tesseract OCR và FFmpeg. Detector dùng FFmpeg để đọc PCM audio; nếu không có audio, phần OCR/damage vẫn có thể chạy nhưng audio proxy không được tính là tín hiệu.

## Chạy local (tùy chọn)

Chỉ dùng hướng dẫn này nếu chủ dự án muốn tự cài dependency trên máy; Docker Compose ở trên không cần các bước này.

```sh
python3.11 -m venv .venv
. .venv/bin/activate
python -m pip install -r worker/requirements-detect.txt
# macOS: brew install tesseract ffmpeg
# Debian/Ubuntu: sudo apt-get install tesseract-ocr ffmpeg
python worker/detect.py uploads/free-fire.mp4
```

## CLI và JSON

Tùy chọn `--sample-fps` mặc định là 5; `--tesseract-cmd` chỉ cần khi chạy local và executable Tesseract không có trong `PATH`:

```sh
docker compose run --rm worker python worker/detect.py uploads/free-fire.mp4 --sample-fps 5
```

Stdout là một JSON object khi chạy thành công:

```json
{
  "video": "uploads/free-fire.mp4",
  "events": [
    {
      "event": "Headshot",
      "status": "confirmed",
      "observed_at_seconds": 12.4,
      "frame": 62,
      "evidence": ["ocr", "damage_red"],
      "signals": {
        "ocr": {"observed": true, "required_frames": 3},
        "damage_red": {"observed": true, "damage_values": [137]},
        "audio": {"available": true, "observed": false}
      }
    }
  ],
  "observability": {
    "audio_available": true,
    "confirmation_rule": "confirmed khi ít nhất 2/3 tín hiệu cùng thời gian"
  }
}
```

`observed_at_seconds` là thời điểm frame đầu tiên thấy candidate. `signals.ocr.frames` giữ text/nhãn của ba frame OCR; `signals.damage_red.frames` giữ từng frame, các chữ số đọc được và `red_ratio_proxy`; `signals.audio` giữ tình trạng audio và proxy transient. Các overlay lặp liên tục trong 1,5 giây được gộp một record. Nếu chỉ có một tín hiệu đã xác minh, record có `status: "uncertain"`, không phải kill đã xác nhận. Lỗi tham số/file đầu vào trả mã 2; lỗi đọc video/OCR trả mã 1 và chẩn đoán ở stderr.

## Kết quả kiểm tra `video1.mp4` trước khi đổi rule

Lần chạy Docker trước đây trên video dài khoảng 67,5 giây chỉ trả `events=[]` vì crop cũ x=55–100%, y=0–35% bỏ sót kill feed thực tế ở khoảng x=20–85%, y=60–90% của video 1920×1080. Sau khi thêm crop fallback, OCR quan sát được `Headshot` tại 24.2s, 38.4s, 55.0s, 57.4s và 66.0s; bốn record là `uncertain` chỉ có OCR, còn 66.0s có thêm damage-number OCR đọc `427` nên `confirmed` theo 2/3 đã xác minh. Audio track có nhưng chỉ là transient proxy, không tính vào evidence; không quan sát thấy `Double`, `Triple` hoặc `Quadra` trong video đó. Kết quả này chỉ là bằng chứng của lần chạy riêng video1, không phải claim độ chính xác trên 3 VOD.

## Case kiểm tra thủ công (chủ dự án chạy)

1. VOD có tiếng và có Headshot: chạy Docker, kiểm tra mỗi event có `signals.ocr.frames` gồm ba frame; không coi audio transient hoặc màu đỏ đơn thuần là bằng chứng, chỉ confirm nếu có OCR + damage-number OCR.
2. VOD không tiếng nhưng có OCR + damage-number OCR: mong đợi `audio_available: false`; vẫn chỉ confirm khi hai tín hiệu đã xác minh, không coi thiếu audio là audio có.
3. Candidate chỉ có OCR hoặc tín hiệu không trùng thời gian: mong đợi record `uncertain`, không tuyên bố kill đã confirm và không suy ra 1v4/thắng round.
4. VOD có Double/Triple/Quadra: kiểm tra nhãn đúng trong OCR frames; Quadra chỉ là nhãn OCR quan sát được, không tự suy ra thắng round.
5. Sai đường dẫn, video không đọc được frame đầu tiên hoặc `--sample-fps 0`: mong đợi stderr và mã thoát khác 0, stdout không chứa JSON kết quả.
6. Đọc bằng chứng: dùng `observed_at_seconds`/`frame` để tìm frame tương ứng, xem `signals.ocr.frames`, `signals.damage_red.frames`, `red_ratio_proxy`, `peak_ratio`, `audio_available`; không coi claim trong workbook là kết quả chạy thật. Ba frame OCR là ba frame được đọc quanh candidate; ba lần OCR không đọc được chữ không đồng nghĩa có ba frame nhìn thấy chữ, và không tự kích hoạt Cắt Tay.

Chưa kiểm chứng detector trên 3 VOD và chưa chạy test suite; audio transient và red pixel ratio chỉ là proxy, không thay thế classifier tiếng headshot hoặc OCR số damage; chủ dự án cần xác nhận các frame thật. Không có fallback Cắt Tay trong worker hiện tại vì chưa có UI cho chức năng đó.

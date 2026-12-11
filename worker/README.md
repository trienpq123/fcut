# Worker detect

`detect.py` là detector MVP cho Free Fire. Script đọc video theo mẫu frame, chỉ OCR vùng tương đối phía trên bên phải (x từ 55% đến 100%, y từ 0% đến 35%), rồi trả các từ khóa nhìn thấy được: `Headshot`, `Double`, `Triple`. Script không suy ra 1v4 và không cắt hoặc render video.

## Chạy bằng Docker Compose (khuyến nghị)

Không cần cài Python hoặc Tesseract trên máy host. Chạy các lệnh từ thư mục gốc của workspace:

1. Tạo `.env` gốc chỉ khi file chưa tồn tại; lệnh này không ghi đè `.env` hiện có:

   ```sh
   if [ ! -f .env ]; then cp .env.example .env; fi
   ```

   Nếu vừa tạo file, đổi các mật khẩu mẫu trong `.env` trước khi dùng Compose. Không commit `.env`.

2. Build image worker:

   ```sh
   docker compose build worker
   ```

3. Đặt VOD cần xử lý vào thư mục `uploads/` của workspace, ví dụ `uploads/free-fire.mp4`, rồi chạy:

   ```sh
   docker compose run --rm worker python worker/detect.py uploads/free-fire.mp4
   ```

   Kết quả JSON được ghi trên stdout; lỗi được ghi trên stderr và có mã thoát khác 0.

Compose mount `./worker` vào `/opt/fcut/worker` và `./uploads` vào `/opt/fcut/uploads` trong container. Vì vậy worker nhìn thấy source và VOD của workspace, còn `--rm` dọn container tạm sau mỗi lần chạy; video không được đưa vào Git. Nếu sửa `detect.py`, chỉ cần chạy lại lệnh `docker compose run`. Nếu sửa `requirements-detect.txt` hoặc `Dockerfile.worker`, phải build lại `docker compose build worker` trước khi chạy.

## Phụ thuộc trong image

- Image dùng Python 3.11 (theo `Dockerfile.worker`).
- Python packages: `opencv-python-headless`, `pytesseract` trong `requirements-detect.txt`.
- Công cụ hệ thống trong image: Tesseract OCR và FFmpeg. Detector này đọc frame qua OpenCV và không gọi FFmpeg trực tiếp, nhưng FFmpeg được giữ cho các task video worker sau.

## Chạy local (tùy chọn)

Chỉ dùng hướng dẫn này nếu chủ dự án muốn tự cài dependency trên máy; Docker Compose ở trên không cần các bước này.

```sh
python3.11 -m venv .venv
. .venv/bin/activate
python -m pip install -r worker/requirements-detect.txt
# macOS: brew install tesseract
# Debian/Ubuntu: sudo apt-get install tesseract-ocr
python worker/detect.py uploads/free-fire.mp4
```

## CLI và JSON

Tùy chọn `--sample-fps` mặc định là 5; `--tesseract-cmd` chỉ cần khi chạy local và executable Tesseract không có trong `PATH`:

```sh
docker compose run --rm worker python worker/detect.py uploads/free-fire.mp4 --sample-fps 5
```

Stdout là một JSON object khi chạy thành công:

```json
{"video":"uploads/free-fire.mp4","events":[{"event":"Headshot","observed_at_seconds":12.4,"frame":62,"ocr_text":"HEADSHOT"}]}
```

`observed_at_seconds` là thời điểm frame đầu tiên mà OCR thấy nhãn; cùng một overlay liên tục không bị lặp mỗi frame. `ocr_text` là phần text OCR đã chuẩn hóa của vùng crop. Nếu không thấy nhãn, `events` là mảng rỗng. Lỗi được ghi vào stderr và trả mã thoát khác 0 (2 cho tham số/file đầu vào không hợp lệ, 1 cho lỗi đọc video/OCR).

## Case kiểm tra thủ công (chủ dự án chạy)

1. Video có overlay `Headshot`: chạy lệnh Compose, mong đợi JSON có `event: "Headshot"` và thời điểm không âm.
2. Video có `Double` hoặc `Triple`: mong đợi đúng nhãn quan sát được; script không thêm trường `1v4`.
3. Video không có ba nhãn: mong đợi `{"events":[]}`.
4. Đường dẫn không tồn tại, video không đọc được frame đầu tiên hoặc `--sample-fps 0`: mong đợi thông báo ở stderr và mã thoát khác 0, stdout không chứa JSON kết quả.
5. Video đọc được ít nhất một frame nhưng kết thúc bình thường: không coi EOF sau các frame hợp lệ là lỗi; mong đợi JSON kết quả.
6. Overlay kéo dài nhiều frame: mong đợi không có một bản ghi cho từng frame; mỗi bản ghi có `frame` và `observed_at_seconds`.

Chưa chạy Docker, video, OCR, FFmpeg hay test tự động theo quy định của task; độ chính xác trên 3 VOD chưa được kiểm chứng.

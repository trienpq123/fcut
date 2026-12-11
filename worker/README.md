# Worker detect

`detect.py` là detector MVP cho Free Fire. Script đọc video theo mẫu frame, chỉ OCR vùng tương đối phía trên bên phải (x từ 55% đến 100%, y từ 0% đến 35%), rồi trả các từ khóa nhìn thấy được: `Headshot`, `Double`, `Triple`. Script không suy ra 1v4 và không cắt hoặc render video.

## Phụ thuộc

- Python 3.11 (Dockerfile.worker của repo dùng Python 3.11; Python 3.10+ là mức tối thiểu dự kiến).
- Python: `opencv-python-headless`, `pytesseract` trong `requirements-detect.txt`.
- Công cụ hệ thống: Tesseract OCR; FFmpeg vẫn là dependency hệ thống của worker/container cho các task video sau, nhưng detector này đọc frame qua OpenCV.

Cài local:

```sh
python3.11 -m venv .venv
. .venv/bin/activate
python -m pip install -r worker/requirements-detect.txt
# macOS: brew install tesseract
# Debian/Ubuntu: sudo apt-get install tesseract-ocr
```

## CLI và JSON

```sh
python worker/detect.py uploads/free-fire.mp4
python worker/detect.py uploads/free-fire.mp4 --sample-fps 5 --tesseract-cmd /usr/bin/tesseract
```

Stdout luôn là một JSON object khi chạy thành công:

```json
{"video":"uploads/free-fire.mp4","events":[{"event":"Headshot","observed_at_seconds":12.4,"frame":62,"ocr_text":"HEADSHOT"}]}
```

`observed_at_seconds` là thời điểm frame đầu tiên mà OCR thấy nhãn; cùng một overlay liên tục không bị lặp mỗi frame. `ocr_text` là phần text OCR đã chuẩn hóa của vùng crop. Nếu không thấy nhãn, `events` là mảng rỗng. Lỗi được ghi vào stderr và trả mã thoát khác 0 (2 cho tham số/file đầu vào không hợp lệ, 1 cho lỗi đọc video/OCR).

## Case kiểm tra thủ công (chủ dự án chạy)

1. Video có overlay `Headshot`: chạy CLI, mong đợi JSON có `event: "Headshot"` và thời điểm không âm.
2. Video có `Double` hoặc `Triple`: mong đợi đúng nhãn quan sát được; script không thêm trường `1v4`.
3. Video không có ba nhãn: mong đợi `{"events":[]}`.
4. Đường dẫn không tồn tại, video không đọc được frame đầu tiên hoặc `--sample-fps 0`: mong đợi thông báo ở stderr và mã thoát khác 0, stdout không chứa JSON kết quả.
5. Video đọc được ít nhất một frame nhưng kết thúc bình thường: không coi EOF sau các frame hợp lệ là lỗi; mong đợi JSON kết quả.
6. Overlay kéo dài nhiều frame: mong đợi không có một bản ghi cho từng frame; mỗi bản ghi có `frame` và `observed_at_seconds`.

Chưa chạy video, OCR, FFmpeg hay test tự động theo quy định của task; độ chính xác trên 3 VOD chưa được kiểm chứng.

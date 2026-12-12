# Rà luồng WBS 1.4 (kiểm tra thực tế)

Tài liệu này ghi lại một lượt chạy được chủ dự án cho phép trên `uploads/video1.mp4` và `uploads/video2.mp4`. JSON, clip và frame dùng để kiểm tra nằm ngoài Git; chỉ các đường dẫn tương đối tới runtime được ghi để dễ tìm lại khi còn ở workspace.

## Cách chạy

Chạy từ thư mục gốc, dùng Docker Compose; mỗi lệnh phải dùng thư mục output mới:

```sh
mkdir -p /tmp/fcut-task14
docker compose run --rm worker python worker/detect.py uploads/video1.mp4 > /tmp/fcut-task14/video1.json
docker compose run --rm worker python worker/cut.py uploads/video1.mp4 \
  --events-json /tmp/fcut-task14/video1.json \
  --output-dir clips/task14-cut-video1-YYYYMMDD
docker compose run --rm worker python worker/preset.py \
  clips/task14-cut-video1-YYYYMMDD/clip-01-review-knock.mp4 \
  --output-dir clips/task14-preset-video1-YYYYMMDD/clip-01
```

Lặp các lệnh với `video2.mp4` và tên thư mục khác. Lượt này được bọc bằng `subprocess.run(..., timeout=180)` cho mỗi detector và `timeout=120` cho cut; preset từng clip có `timeout=90`. Không chạy test suite và không tạo test tự động. Preset mặc định không truyền caption, nhạc hoặc SFX; do đó không tự thêm nội dung hay tài sản chưa được cấp quyền.

## Kết quả lượt chạy

| Bước | video1 | video2 | Kết quả |
| --- | --- | --- | --- |
| Detector | `/tmp/fcut-task14-20261212/video1.json`, 6 event | `/tmp/fcut-task14-20261212/video2.json`, 7 event | Cả hai hoàn tất trong timeout; mọi event trả về đều `uncertain`/`review_required`. |
| Cut | `clips/task14-cut-video1-20261212/`, 4 clip | `clips/task14-cut-video2-20261212/`, 5 clip | Cut thành công; thời gian Docker đo được lần lượt 11,08s và 8,07s. |
| Preset | `clips/task14-preset-video1-20261212/`, 4 clip | `clips/task14-preset-video2-20261212/`, 5 clip | 9/9 clip render thành công; output 1080x1920, duration khớp video. |

Các output preset giữ audio stream theo `ffprobe`; 8/9 clip có duration audio bằng video, clip video2 cuối có audio 5,689s so với video 5,700s do mã hóa AAC. Đây là kiểm tra metadata, không phải xác nhận đã nghe nội dung audio.

### Mốc đối chiếu trực quan

- `video1.mp4` tại 2,4s và 14,4s: frame thật có biểu tượng người gục trắng trên nền cam lớn, cùng giao diện gameplay/HUD. Detector lượt này không tạo event ở hai mốc; đây là pha quan sát được nhưng bị bỏ sót, không được đổi thành Headshot/Kill.
- `video2.mp4` tại 7,2s: frame thật có biểu tượng gục trắng/vàng và số đỏ; detector tạo `Knock` uncertain tại 7,2s, cùng các mốc 10,0s và 15,0s. Không đủ căn cứ để xác nhận headshot, kill, phe hay audio.
- Frame preset đại diện tại local 3s của clip video1 `clip-01` và video2 `clip-01` cho thấy layout blur mặc định vẫn có dải đen lớn vì input của `cut.py` đã là 1080x1920 với gameplay ngang được pad. Bản xử lý đã kiểm tra ở task trước với `--remove-pad-16x9` giữ gameplay/HUD rõ hơn; cờ này chỉ dùng khi user xác nhận clip là nguồn ngang đã pad, không tự áp dụng cho video dọc.

Danh sách detector thực tế của lượt này:

- video1: `Knock` 25,2; `Knock` 38,2; `Headshot` 55,8; `Headshot` 57,8; `Headshot` + `Knock` 65,4 (tất cả uncertain).
- video2: `Knock` 7,2; 10,0; 15,0; 38,8; 44,6; 56,0 và `Head Reaper` 57,4 (tất cả uncertain).

## Giới hạn và case thủ công

1. Xem frame nguồn tại 2,4/14,4 của video1 và 7,2 của video2, rồi đối chiếu `observed_at_seconds` trong JSON; không coi màu đỏ, biểu tượng gục hoặc OCR đơn lẻ là Headshot/Kill.
2. Mở manifest trong hai thư mục `task14-cut-*`, kiểm tra khoảng trước/sau, mốc 7–8s của video2 và xem frame đầu/cuối clip; ghi riêng pha detector bỏ sót với pha bị gộp/cắt thiếu.
3. Mở cả preset mặc định và bản `--remove-pad-16x9` (nếu user đã xác nhận nguồn ngang) để chọn trade-off: blur giữ khung/HUD nhưng gameplay nhỏ, bỏ pad làm nền mờ có tác dụng; crop có thể mất HUD mép.
4. Kiểm tra duration và audio stream bằng `ffprobe`; không kết luận audio đã được nghe nếu chưa nghe trực tiếp.

Lượt này không chứng minh bao phủ toàn bộ pha, không suy ra 1v4/thắng round, không khẳng định độ chính xác tổng quát và không thay thế kiểm tra chủ dự án trên VOD khác.

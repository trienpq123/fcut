# Báo cáo kiểm thử thủ công WBS 3.1

Ngày kiểm tra: 2026-12-13. Kiểm tra trên ứng dụng Docker đang chạy tại
`http://127.0.0.1:8006`, bằng tài khoản local đã có; không gửi video ra ngoài và
không đăng TikTok.

## Dữ liệu trong phạm vi

Workspace chỉ có hai VOD nguồn thật:

| VOD | Thông tin đã đọc bằng `ffprobe` | Kết quả quan sát |
| --- | --- | --- |
| `uploads/video1.mp4` | 67,5s, 1920×1080, 60fps, H.264 + AAC | DB đã có một lần upload/cắt hoàn thành (video #5, 6 candidate; các clip #21–24). Frame clip #21 còn HUD, kill feed và chữ Headshot. |
| `uploads/video2.mp4` | 58,7s, 1024×576, 30fps, H.264 + AAC | Đã chạy upload/cắt mới với tên test `task31-video2.mp4` (video #7). Sau khoảng 45s chuyển `queued → processing → completed`, 7 candidate, tạo clip #29–33. |

Không có VOD thứ ba nên không tuyên bố đạt yêu cầu “3 VOD”. Các VOD/clip/database
đã có được giữ nguyên; lần upload mới dùng tên test riêng để phân biệt.

## Luồng đã kiểm tra

1. Đăng nhập và mở dashboard: HTTP 200, hiển thị trạng thái VOD và danh sách clip.
2. Upload hợp lệ `uploads/video2.mp4` với tên multipart `task31-video2.mp4`: HTTP
   302 về dashboard; trạng thái DB thực tế là `queued`, sau khoảng 45s là
   `completed`, `event_count=7`.
3. Mở editor clip #29: HTTP 200; giao diện có caption Unicode, màu Giật Giật /
   Cinematic, slow-mo 0,8×, range trim đầu/cuối và nút export. Đã lưu
   `GÁNH TEAM – 100% chuẩn!`, màu Cinematic, slow-mo bật, trim 0,5–6,5s; JSON
   `edit_settings` trong DB khớp các giá trị này.
4. Export clip #29: HTTP 302 xếp queue, sau đó `completed`; file mới là
   `clips/exports/29-57ae76dc4fff.mp4`. `ffprobe` cho thấy 7,458s, 1080×1920,
   H.264 + AAC. Thời lượng phù hợp trim 6,0s chạy 0,8× (xấp xỉ 7,5s).
   Frame đã xem có caption tiếng Việt, dấu gạch dài và `%` hiển thị; gameplay/HUD
   còn nhìn được. Audio stream tồn tại (AAC, khoảng 7,453s); chưa tuyên bố đã
   nghe trực tiếp.
5. Ghép highlight mới từ clip #30 rồi #29: highlight #5 chuyển queued →
   completed; file `clips/highlights/5-7386d1f7d4ae.mp4`, 12,469s, 1080×1920,
   H.264 + AAC. Frame đầu khớp clip #30; frame sau có caption/khung hình của
   clip #29, phù hợp thứ tự yêu cầu. Tải file bằng owner trả HTTP 200
   `video/mp4`.
6. Clip/export/highlight của owner đều trả HTTP 200. Truy cập khi chưa đăng nhập
   bị chuyển về login (HTTP 302). Chưa có credential của user thứ hai để kiểm tra
   403 trực tiếp, nên case user khác vẫn là chưa kiểm chứng trong lượt này.
7. POST upload không có file bị chuyển về dashboard (validation path); không tạo
   VOD mới. Không chạy test suite hoặc test tự động.

## Giới hạn và vấn đề chuyển cho task 3.2

- Detector không phải danh sách đầy đủ: video1 từng bỏ sót biểu tượng ở khoảng
  2,4s và 14,4s; video2 quanh 7–8s vẫn cần review candidate uncertain. Các nhãn
  `Knock`/`Headshot` trong DB không được dùng để suy ra 1v4 hoặc thắng round.
- Hai VOD đều có audio stream theo `ffprobe`, nhưng lượt này chỉ xác nhận stream
  và thời lượng, chưa nghe trực tiếp để đánh giá tiếng headshot/nhạc.
- Output dọc giữ khung 1080×1920 và gameplay có vùng đen do pad; việc crop/blur
  không được coi là đã bảo toàn mọi HUD ở mọi layout.
- Chưa đăng TikTok và chưa gửi dữ liệu ra ngoài; chủ dự án có thể xem các file
  runtime ở các đường dẫn trên. Các ảnh/frame đối chiếu chỉ nằm trong thư mục
  tạm `/tmp`, không đưa vào Git.

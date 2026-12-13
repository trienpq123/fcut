# Task 3.2 – sửa lệch thời gian, HUD và caption

## Phạm vi

Bản sửa chỉ xử lý các lỗi làm clip khó dùng: cắt mốc phải bám timestamp hơn, caption không che HUD phía trên và caption dài không tràn khung. Không suy đoán lại event, không đổi rule detector, không triển khai tracking/crop thông minh.

## Thay đổi

- `worker/cut.py` seek sau khi mở input rồi encode lại đoạn cắt, thay vì seek nhanh trước input có thể nhảy keyframe; thêm `avoid_negative_ts` để mốc đầu không lệch do PTS âm.
- Caption preset mặc định ở đáy, giới hạn 72 ký tự, xuống tối đa 3 dòng, font co theo khung và `fix_bounds`; caption quá dài bị báo lỗi. Export Laravel dùng cùng giới hạn/word-wrap và vùng đáy, FormRequest/UI đồng bộ `maxlength=72`.
- Không đổi thời lượng nguồn, zoom, audio game hay dữ liệu clip; caption vẫn là textfile tạm và bị xóa sau export.

## Kiểm tra thủ công cho chủ dự án

1. Cắt một event gần đầu video và một event gần cuối, đối chiếu frame đầu/cuối với `start_seconds`/`end_seconds` trong manifest; xác nhận không thiếu vài frame do keyframe.
2. Nhập caption tiếng Việt có dấu, `%`, dấu nháy, dấu phẩy và dấu hai chấm; nhập caption dài hơn 72 ký tự để xác nhận FormRequest báo lỗi, sau đó nhập caption trong giới hạn để xem xuống dòng ở đáy không che kill feed.
3. Với clip có HUD sát đáy, xem output có caption và không có caption; preset vẫn không cam kết giữ mọi HUD nếu người dùng tự bật crop/zoom.
4. So sánh clip có/không audio; bản sửa không thay đổi luồng giữ audio và không tự thêm nhạc.

Task này chưa chạy lại VOD/FFmpeg theo chỉ đạo chủ dự án; các bước trên là case để chủ dự án kiểm tra thực tế. Detector vẫn có thể bỏ sót pha và caption đáy chỉ giảm nguy cơ che HUD, không chứng minh an toàn mọi layout.

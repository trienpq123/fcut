# Các task còn thiếu sau khi cập nhật giao diện

Giao diện landing và workspace dựa trên hai mẫu của chủ dự án. Danh sách này mô tả phần chưa có dữ liệu hoặc chức năng thật; thứ tự ưu tiên là đề xuất để bàn giao tiếp, không coi các mục là đã triển khai.

## Trang chi tiết project (trình dựng kiểu CapCut)

Khung giao diện đã có theo mẫu: thư viện pha (lọc theo nhãn, thumbnail lấy từ khung đầu clip), trình phát, panel chi tiết, timeline 3 track.

**Đã dùng chức năng thật:**
- Xem trước từng pha và phát cả timeline theo thứ tự.
- Thêm, kéo thả sắp xếp, xóa pha trên track Video chính.
- Nút "Mở editor clip" để trim, caption, màu, export từng pha.
- "Xuất video" gửi các pha theo thứ tự timeline sang chức năng ghép highlight hiện có (2–20 pha).

**Luồng theo project (đã làm):** mọi upload và cắt nhanh nằm trong project; timeline lưu trên server có phiên bản; video cắt xong tự đẩy pha vào track Video chính (thay đúng chỗ video gốc nếu đang ở timeline). Trang chủ chỉ hiện project nổi bật, các pha đã cắt và video đã export.

Các task còn thiếu, theo thứ tự đề xuất:

- ~~**NLE-1 — Lưu timeline trên server**~~ — đã làm (timeline + `timeline_version` trên bảng projects).
- ~~**NLE-2 — Thư viện theo project**~~ — đã làm (tab Video gốc + Pha đã cắt chỉ của project).
- **NLE-3 — Trim và tách trên timeline:** kéo mép pha để cắt bớt, công cụ "Tách" tại đầu phát; xuất theo đoạn đã trim.
- **NLE-4 — Xuất theo project:** trạng thái và file xuất hiển thị ngay trong trang project (hiện chuyển về dashboard), chọn 1080p/fps, bỏ giới hạn 20 pha nếu cần.
- **NLE-5 — Track hiệu ứng:** slow-mo (0.5x chỉ khi VOD 60fps, 0.8x khi 30fps), rung màn hình, zoom; tối đa 2 hiệu ứng cùng lúc (Phase1-Bo-Sung-Rule).
- **NLE-6 — Màu đồng đều:** tương phản, bão hòa, template Giật Giật / Cinematic / Hài; xem trước không cần render lại.
- **NLE-7 — Âm thanh:** track nhạc nền từ thư viện nhạc được cấp quyền, ducking, âm lượng nhạc / tiếng game, khớp nhịp Beat-sync. Cần có tài sản nhạc trước.
- **NLE-8 — Gợi ý thông minh:** gợi ý màu, nhạc, thứ tự pha theo loại pha; chỉ làm khi đã có NLE-5 → NLE-7.
- **NLE-9 — Tự lưu nháp và Reset** về bản auto-cut gốc (Phase1-Bo-Sung-Rule mục 7).

## Ưu tiên cao — hoàn thiện luồng project

1. ~~**PE 1.2 — Video theo project**~~ — đã làm: upload nhiều video vào project, không tự cắt.
2. **PE 1.3–1.4 — Timeline và preview:** đã có thêm/sắp xếp/xóa video gốc và pha, lưu server, phát theo thứ tự. Còn thiếu: tua tới vị trí bất kỳ trên cả timeline, thời lượng thật của video gốc trên thước thời gian.
3. ~~**PE 2.1–2.2 — Cắt nhanh trong project**~~ — đã làm: selectbox chọn video để cắt; thành công thì pha thay video gốc trên timeline (hoặc nối cuối); lỗi/không có pha giữ timeline.
4. **PE 2.3–2.4 — Phân loại và chỉnh tay:** cho người dùng tự đặt nhãn, lọc, trim và chia/sắp xếp đoạn.

## Ưu tiên trung bình — bổ sung thông tin và điều khiển trong mẫu

5. **Thumbnail project từ video thực:** lưu/hiển thị thumbnail được phép sử dụng, có trạng thái khi chưa có ảnh. Thẻ hiện chỉ hiển thị tên và ngày tạo thật; phần hình là họa tiết, không phải thumbnail video.
6. **Tìm project/VOD:** tìm theo tên và có trạng thái không tìm thấy.
7. **Thư viện nhạc và âm thanh:** người dùng tải/chọn tài sản có quyền sử dụng, điều chỉnh âm lượng/ducking khi chức năng thực sự hỗ trợ. Mẫu có các bài nhạc nhưng dự án chưa có asset được cấp quyền.
8. **Tiến độ và kết quả theo project:** gắn hàng đợi và clip vào đúng project; hiển thị trạng thái/bằng chứng thực, không khẳng định headshot/1v4 khi chưa đủ căn cứ.

## Ưu tiên sau — mở rộng dựng clip

9. **PE 3.1–3.3 — Caption, hiệu ứng và export timeline:** chỉnh theo đoạn và xuất project; tái sử dụng chức năng clip hiện có khi phù hợp.
10. **Kho đã xuất và tùy chọn khác:** quản lý file xuất theo project; chỉ thêm gói Pro, thống kê và chức năng bổ sung khi có yêu cầu và dữ liệu thật.

Các ưu tiên có thể thay đổi theo chỉ đạo tiếp theo của chủ dự án. Không sử dụng những con số minh họa, thumbnail trò chơi hay trạng thái worker trong ảnh mẫu như dữ liệu thực.

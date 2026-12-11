# Nguyên tắc làm việc

Trước khi thực hiện task, đọc [quy tắc coding](docs/coding-guidelines.md) và áp dụng theo phạm vi task.

- Ưu tiên cách đơn giản nhất giúp chủ dự án dùng được MVP theo WBS. Không tự mở rộng phạm vi, thêm kiến trúc, quy trình hay yêu cầu chưa cần thiết.
- Khi rà soát hoặc đề xuất cải tiến, phân biệt điều thật sự ngăn MVP chạy được với ý tưởng có thể để sau. Trình bày ngắn gọn, cụ thể; không biến vấn đề nhỏ hoặc giả định thành dự án mới.
- Không tự khẳng định điều chưa kiểm chứng. Nêu rõ giới hạn thực tế, nhưng chỉ đưa ra bước xử lý vừa đủ cho task hiện tại.
- Mỗi agent chỉ sửa phạm vi được giao; báo rõ việc đã làm và giới hạn chưa kiểm chứng. Chủ dự án tự test; agent không chạy test hoặc viết test tự động, chỉ chuẩn bị các test case thủ công chính. Mỗi task có PR riêng kèm giải thích dễ hiểu.
- Bài học: đã từng làm phức tạp hóa việc rà WBS bằng cách đưa ra quá nhiều yêu cầu và quy trình. Trước mỗi đề xuất, tự hỏi: việc này có thực sự cần để bản đầu dùng được không? Nếu không, để sau.

- Quy trình nhánh, PR và bảo toàn code: đọc [quy trình nhánh, PR và bảo toàn code](docs/workflow.md) trước khi bắt đầu task.

## Nguồn tài liệu sản phẩm

- Khi làm task sản phẩm, đọc `Tong-Hop-Gon-Gang-Final.xlsx` (sheet `Tong Hop Gon Gang`, đặc biệt dòng 4 và 8–12) và `Phan-Tich-10-Video-Hot-Rule-Chuan.xlsx` (sheet `Rule Detect Chuan`) trước; đối chiếu WBS và chỉ đạo mới nhất của chủ dự án.
- Chỉ tra các workbook/tài liệu chi tiết khác khi cần cho phạm vi task. Phân biệt rule/yêu cầu cần triển khai với claim thực nghiệm chưa kiểm chứng; không dùng claim trong tài liệu thay cho kết quả chạy thật. Nếu nguồn mâu thuẫn hoặc cần giả định quan trọng, báo điều phối viên thay vì tự tuyên bố đạt.
- Khi commit nguồn tài liệu, chỉ đưa đúng file được giao; giữ nguyên file cá nhân, VOD, dependency và workbook ngoài phạm vi. Không thay đổi quy tắc test: chủ dự án tự test theo chỉ đạo hiện hành.

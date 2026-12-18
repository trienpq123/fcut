# Tử Chiến Clips · web MVP (WBS 2.1)

Ứng dụng trong phạm vi MVP: đăng ký/đăng nhập, tải VOD MP4/MOV, xem clip thật worker tạo, editor review và export nền từng clip của user. Upload lưu vùng private theo `user_id`; chỉ người sở hữu mới mở, sửa tùy chọn hoặc tải export qua policy. Không có dữ liệu mẫu hay suy đoán 1v4.

## Chạy local bằng Docker

Từ thư mục gốc repository, tạo `.env` từ `.env.example` nếu chưa có (không ghi đè `.env` hiện tại):

```sh
test -f .env || cp .env.example .env
docker compose build web
docker compose up -d web mysql redis
```

Mặc định web ở `http://localhost:8000`. Nếu cổng đã dùng, chọn cổng khác khi chạy riêng, ví dụ `docker compose run -d --rm -p 8001:8000 web`; khi đó vẫn cần `mysql` và `redis` đang chạy. Image web chứa Python, OpenCV/Pillow, FFmpeg và Tesseract để gọi `worker/detect.py` và `worker/cut.py`; worker mount read-only vào web. Queue Redis chạy trong tiến trình queue của container web, nên request upload trả về ngay và trạng thái được cập nhật nền.

`docker/php/uploads.ini` cho phép request multipart tới 2GB; Laravel vẫn kiểm tra tối đa 2GB và chỉ nhận MP4/MOV. Queue/cache dùng Redis (`QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`); job video tối đa 21600 giây, detector tối đa 19800 giây và cutter tối đa 1200 giây. Redis `retry_after` tối thiểu 22200 giây, kể cả khi cấu hình cũ nhỏ hơn, để không giao lại job còn chạy. Đây là giới hạn cao hơn, không bảo đảm mọi VOD hoàn thành trước hạn. Entrypoint chạy package discovery và migration đồng bộ trước, chỉ mở HTTP/queue khi bootstrap thành công; nếu queue process chết, web dừng theo và container báo lỗi thay vì để trạng thái giả là đang xử lý. Không đưa `.env`, VOD, `uploads/`, `clips/` hoặc runtime vào Git. Khi cập nhật code hoặc entrypoint cần build và tạo lại container web theo cấu hình hiện dùng; không reset volume MySQL/Redis.

Kiểm tra thủ công video dài: sau khi cập nhật image và worker, upload hoặc chạy lại qua luồng hợp lệ một VOD dài, ghi thời gian và xác nhận job không bị dừng ở 900 giây; đối chiếu candidate với video thật, bao gồm biểu tượng xuất hiện ngắn và đoạn không có pha. So sánh các mốc với bản cũ trên cùng đoạn ngắn, kiểm tra video không audio, đường dẫn sai, và xác nhận Redis `retry_after` lớn hơn timeout job kể cả với cấu hình cũ. Chưa đo tốc độ hay xác minh độ bao phủ của thay đổi này trên VOD dài.

Với job mới, dashboard hiển thị giai đoạn đọc audio, quét, xác minh candidate hoặc cắt; khi quét có mốc video, thời gian đã chạy, tốc độ trung bình tính cả đọc audio và tổng thời gian/số lượt OCR. Thời lượng lấy từ metadata chỉ là ước tính; mốc đã quét không có nghĩa cả job đã hoàn thành. Các job khởi động trước bản cập nhật không gửi tiến độ này. Tiến độ được cache tạm, chỉ chủ video xem được; nếu cache không sẵn sàng thì tiếp tục xử lý mà không có tiến độ.

Kiểm tra thủ công: chạy VOD ngắn và dài, xem các giai đoạn chuyển đúng, so mốc đã quét với thời gian video, xem trạng thái kết thúc sau khi tải lại; thử video không audio và truy cập tiến độ bằng tài khoản khác. So sánh candidate, mốc và bằng chứng OCR trước/sau trên cùng đoạn, nhất là frame xuất hiện ngắn và nhiều nhãn cùng frame; đo thời gian và số lượt OCR. Chưa chạy các case hoặc đo mức tăng tốc trong thay đổi này.

## Luồng và trạng thái

Sau upload, Video ở trạng thái `uploaded`; khi bấm Cắt nhanh trong project, Video chuyển `queued` → `processing` → `completed`, hoặc `no_events` nếu detector không quan sát được event, hoặc `error` kèm thông báo. Worker ghi JSON runtime trong vùng private, gọi detector rồi cut theo manifest; clip tạo ra được ghi ownership của user và hiển thị dashboard. Candidate vẫn cần review frame: UI không biến uncertain thành kill/headshot chắc chắn.

### Vì sao dùng các cơ chế Laravel này

- `LoginRequest`, `RegisterRequest`, `ProjectVideoUploadRequest` và `TimelineRequest` là Form Request: mỗi request tự khai báo `authorize()`, rules và thông báo tiếng Việt; controller nhận dữ liệu đã qua `validated()` và chỉ điều phối HTTP.
- `ClipPolicy` giới hạn thao tác xem file theo `clip.user_id`; route không mở trực tiếp thư mục upload. Eloquent giữ quan hệ `User`–`Video`–`Clip` và cast thời gian/trạng thái cần thiết.
- `ProcessVideo` vẫn là queue job duy nhất cho pipeline nhiều bước detect → cut, dùng Redis và cập nhật trạng thái/lỗi thật; chưa thêm service/repository/interface vì MVP chỉ có một luồng sử dụng.
- `VideoProcessingService` đảm nhiệm nghiệp vụ nhiều bước detect → ghi JSON events → cut → đọc manifest → lưu Clip. Job chỉ giữ cấu hình queue, inject service vào `handle()` và đưa exception cho `failed()` cập nhật trạng thái `error`; không dùng repository/interface chỉ để thêm layer.
- JSON detector/manifest hỏng hoặc clip bị thiếu/ra ngoài thư mục `clips` sẽ làm job lỗi rõ ràng, không âm thầm bỏ qua rồi gắn `no_events`.

## Thử cắt lại video lỗi

**Luồng theo project:** tạo project → trong project, tab **Video gốc** upload một hoặc nhiều video (chỉ lưu, trạng thái `uploaded`) → chọn video ở selectbox **Cắt nhanh** (hoặc nút trên từng dòng) để xếp hàng cắt; video `error`/`no_events` có thể **Cắt lại**. Khi cắt xong, các clip mới được đẩy vào timeline của project (lưu trên bảng `projects`, cột `timeline` + `timeline_version`): thay đúng chỗ video gốc nếu video đang nằm trên track Video chính, nếu không thì nối cuối. Editor đang mở mà lưu timeline với phiên bản cũ sẽ nhận 409 và tải lại, nên không ghi đè các pha vừa được đẩy vào. Trang chủ chỉ hiển thị project nổi bật, các pha đã cắt nhanh (kèm khay ghép) và video đã export; không còn upload hay thử lại ở trang chủ.

Case thủ công: với video lỗi của chính mình, bấm thử lại và theo dõi `Đang chờ` → `Đang xử lý` → kết quả; bấm hai lần liên tiếp để kiểm tra không tạo hai job; thử video của người khác, video không lỗi, video thiếu file nguồn và Redis không sẵn sàng. Với video từng có clip trước lỗi, xác nhận clip cũ còn nguyên và xem các clip mới. Chưa chạy các case này trong task.

## Project editor – quản lý project (PE 1.1)

Từ dashboard chọn **Quản lý project** để tạo, xem danh sách, mở lại và đổi tên project. Mỗi project thuộc tài khoản đã tạo; project của tài khoản khác không truy cập được. Task này chưa có thư viện video hoặc timeline, dữ liệu VOD/clip cũ được giữ riêng và chưa tự chuyển vào project.

Case thủ công: tạo hai project, đổi tên một project, đăng xuất/đăng nhập và mở lại; nhập tên rỗng hoặc quá 120 ký tự để kiểm tra thông báo; đăng nhập tài khoản khác và thử đường dẫn project để xác nhận không truy cập được; xác nhận VOD/clip cũ vẫn hiện ở dashboard. Chưa chạy ứng dụng hoặc test trong task này.

## Editor review (WBS 2.2)

Từ thư viện, bấm một clip để mở editor của chính user đó. Preview phát file clip thật; caption Unicode được hiển thị trên video, màu `Giật Giật`/`Cinematic` áp dụng filter preview, slow-mo bảo thủ ở playback rate 0,8× (editor chưa có FPS nguồn đáng tin để tự chọn 0,5×), và trim đầu/cuối có cả range kéo lẫn số, giới hạn theo duration metadata video sau khi tải. Khi đang phát hoặc tua qua biên, preview đưa playhead về trong khoảng đã chọn và dừng ở cuối. Nút lưu ghi các lựa chọn vào cột JSON `clips.edit_settings` qua `ClipEditorRequest`; đây là metadata review, chưa tạo file render và không thay đổi VOD/clip nguồn.

Hiện repository không có ba asset nhạc hợp lệ được cấp quyền, nên editor chỉ hiển thị `Không dùng nhạc` và không bịa bài/URL; vì vậy WBS yêu cầu chọn 1 trong 3 bài chưa đáp ứng đầy đủ. Khi có asset thật, cần bổ sung lựa chọn và luồng preview riêng; task này không tự thêm nhạc. Tùy chọn trim/slow-mo/màu/caption chỉ tác động preview và metadata, không phải export.

## Export nền (WBS 2.3)

Editor cho chọn giữ nguyên clip, hoặc bỏ viền 16:9 để tạo nền mờ. Chỉ chọn bỏ viền khi clip là nguồn ngang 16:9 đã được bước cắt đệm vào giữa khung dọc; không tự nhận diện viền đen. Bản giữ toàn khung giữ HUD nhưng gameplay vẫn nhỏ; bản gameplay lớn hơn cắt hai mép khoảng 10% mỗi bên và có thể mất HUD/kill feed. Preview hiện clip gốc; lưu lựa chọn rồi export và xem bản xuất. Clip cũ không bị sửa, có thể export lại.

Kiểm tra thủ công: với clip cắt từ video ngang 16:9, export lại cả ba bố cục, đối chiếu HUD/damage ở pha gục và vị trí caption, kiểm tra thời lượng và audio. Với clip dọc thật hoặc nguồn tỷ lệ khác, chọn giữ nguyên và xác nhận không bị cắt. Kiểm tra lưu/tải lại lựa chọn, export lại clip đã hoàn thành và lỗi input; chưa chạy các case này trong thay đổi bố cục.

Trong editor, bấm `Export clip` để tạo job Redis nền. Worker đọc JSON editor hiện tại, kiểm tra clip nguồn thuộc `clips/`, dùng FFmpeg render file mới H.264 1080×1920 trong `clips/exports/`, rồi cập nhật `queued` → `processing` → `completed` hoặc `error`; clip nguồn không bị ghi đè. Trim áp dụng cả video và audio nếu có, slow-mo dùng 0,8× bảo thủ, caption Unicode dùng textfile + DejaVu Sans, màu áp dụng filter; hiện không ghép nhạc vì chưa có asset hợp lệ. Chỉ file export `completed` mới có link tải và route vẫn kiểm tra owner/path.

Route tải export là `clips.export.file` (`GET /clips/{clip}/export/file`). Nếu editor báo `Route [clips.export.file] not defined`, container đang chạy image cũ (hoặc cache route cũ), không phải URL để đoán lại: build/recreate web từ commit hiện tại, để entrypoint chạy `optimize:clear`, package discovery và migration trước khi mở web/queue. Ví dụ môi trường thử riêng: `docker compose build web && docker compose run --rm -p 8007:8000 web`; không dừng container/volume đang phục vụ người dùng, và không chạy `route:cache` thủ công từ source cũ.

## Case thủ công

1. Đăng ký tài khoản mới, đăng nhập, upload MP4 hợp lệ; xác nhận redirect nhanh, thấy `Đang chờ`/`Đang xử lý`, sau đó `Hoàn thành` và link clip mở được.
2. Upload MOV hợp lệ; đăng nhập tài khoản khác rồi thử URL clip cũ: policy phải từ chối (HTTP 403), không trả nội dung clip.
3. Chọn `.txt`, MP3 hoặc file vượt 2GB: bị từ chối rõ ràng, không tạo Video.
4. Dùng VOD không có pha quan sát được: trạng thái `Không có pha`, không tạo clip giả; worker lỗi thì trạng thái `Lỗi` có thông báo.
5. Với video1/video2, đối chiếu frame quanh video1 khoảng 2,4s và 14,4s, video2 khoảng 7–8s. Đây là các mốc cần review; riêng kết quả detector đã quan sát video2 khoảng 7,2s ở trạng thái `uncertain`, không được gọi là bỏ sót chắc chắn. Cảnh báo không phải bằng chứng Headshot, Quadra, 1v4 hay điểm số.
6. Bật/tắt sáng/tối, thu nhỏ màn hình và dùng bàn phím để kiểm tra focus/label. Font UI là font hệ thống, không request tài nguyên bên ngoài.
7. Trong một clip thuộc tài khoản, kéo range đầu/cuối và nhập số tương ứng, tua qua biên khi đang phát, nhập caption có dấu/`%`, đổi màu, bật slow-mo 0,8×, đặt trim hợp lệ rồi bấm lưu; tải lại trang và xác nhận JSON/preview giữ lựa chọn. Đặt trim âm, vượt duration hoặc end không lớn hơn start: Form Request phải từ chối bằng tiếng Việt.
8. Đăng nhập user khác mở URL editor hoặc gửi PUT lưu clip: policy phải từ chối (HTTP 403), không lộ JSON hay video.
9. Với clip thuộc user, bấm Export; refresh đến `Đang render` rồi `Hoàn thành`, tải MP4 và đối chiếu duration, kích thước 1080×1920, caption/màu/slow-mo, audio nếu nguồn có. Upload/kiểm tra clip nguồn từ video1 và video2 nếu có; xác nhận mỗi output nằm trong thư mục mới, clip nguồn vẫn phát được.
10. Gửi export từ user khác hoặc đoán URL export: phải nhận 403/404; gây lỗi worker an toàn (ví dụ nguồn thiếu trong môi trường test tách biệt) phải hiển thị `Lỗi`, không báo hoàn thành giả.

Khi kiểm tra, xem JSON/manifest runtime và frame clip thay vì chỉ dựa `completed`; `completed` chỉ nói worker tạo được file, không phải mọi event đã nhận diện. Task này không chạy test suite/test tự động; các case trên là hướng dẫn kiểm tra thực tế.

Kết quả kiểm tra HTTP sau khi sửa kiểu response: tài khoản sở hữu nhận `200`, `Content-Type: video/mp4`, hỗ trợ `Range` trả `206`; tài khoản khác nhận `403`. Container thử `8007` từ image mới của commit này đã chạy `optimize:clear`, route list có cả `clips.export` và `clips.export.file`, trang editor trả `200`, link route tải thực trả `200 video/mp4`; container `8006` đang có image cũ không có route này và không được dừng trong kiểm tra. Khi triển khai bản sửa, cần `docker compose build web` rồi recreate đúng container web theo cách triển khai của workspace (ví dụ `docker compose up -d --force-recreate web` trong lúc bảo trì); không reset volume MySQL/Redis.

## Giới hạn hiện tại

Kiểm tra thực tế task 2.3 trên container thử riêng cổng 8007: clip video2 (clip 11) export qua HTTP/Redis đạt `completed`, mất khoảng dưới 5 giây, file `clips/exports/11-d8f24726dad9.mp4` có H.264/AAC, 1080×1920, 7,766s so với source 7,800s; tải owner trả 200 `video/mp4`, user khác trả 403. Clip video1 (clip 21, thiết lập đã lưu màu Cinematic) chạy qua service trong container đạt `completed` khoảng 2,3s, file `clips/exports/21-c99e38ebfda4.mp4` có H.264/AAC, 1080×1920, 4,983s so với source 5,000s; không còn caption temp trong runtime. Đây là hai output kiểm tra local, không phải cam kết chất lượng tổng quát; chưa kiểm tra bằng mắt/audio bằng trình phát trong task này.

Xử lý phụ thuộc CPU, Tesseract/FFmpeg và queue; VOD dài có thể mất nhiều phút. Video không tiếng hoặc OCR không rõ có thể trả `no_events`; audio chưa là classifier. Detector có thể bỏ sót biểu tượng/mốc (đặc biệt video1 2,4s và 14,4s như quan sát trước), nên UI không tuyên bố chính xác tổng quát hay danh sách đầy đủ. MVP không chạy đồng thời nhiều job lớn và chưa có retry tự động; cần xem lại clip trước khi dùng tiếp.

### Kiểm tra thủ công editor → export (image thử 8007)

- Video1: lưu clip test riêng với trim `0,5–4,0s`, slow-mo `0,8×`, màu `Cinematic`, caption Unicode `ĐẸP 100%: CÂN, GÁNH TEAM`; HTTP lưu trả `302`, job đi qua `queued` → `processing` → `completed` khoảng vài giây. File `clips/exports/25-204efad50742.mp4` có H.264/AAC, `1080×1920`, dài `4,354s` so với kỳ vọng `(4,0−0,5)/0,8 = 4,375s`; frame đã xem thấy caption vàng và màu cinematic. `volumedetect` đo audio có nội dung (`mean -11,6 dB`, `max -0,0 dB`); đây là đo stream, không phải tuyên bố đã nghe trực tiếp.
- Video2: lưu clip test riêng với trim `0,4–6,8s`, slow-mo tắt, màu `Giật Giật`, caption `KNOCK: 100%, TEST`; HTTP lưu/export trả `302`, job hoàn thành khoảng vài giây. File `clips/exports/26-a6cf3045332b.mp4` có H.264/AAC, `1080×1920`, dài `6,367s` so với kỳ vọng `6,4s`; frame đã xem thấy caption vàng và hình gameplay. `volumedetect` đo audio (`mean -21,5 dB`, `max -2,1 dB`), chỉ xác nhận stream/biên độ chứ chưa khẳng định nghe trực tiếp.
- Quyền/lỗi: chủ clip video2 tải `200 video/mp4` (2.095.284 bytes); tài khoản khác nhận `403`; trim không hợp lệ (start `7,5`, end `7,8` trên clip 7,8s) bị Form Request redirect lại editor và không ghi thiết lập. Caption chứa `%` trước đây làm drawtext lỗi/không hiện; đã sửa bằng escape `%` khi ghi textfile và kiểm tra lại frame video1 thấy nguyên văn.

Đây là output runtime của dữ liệu test cô lập, không đưa clip/JSON vào Git; kết quả không phải cam kết mọi VOD. Chưa có ba asset nhạc hợp lệ nên cả hai case dùng `music=none`; chưa kiểm tra nghe trực tiếp, chỉ đo stream bằng ffprobe/volumedetect. Container thử 8007 do task tạo đã được dừng sau kiểm tra; container 8006, volume và dữ liệu có sẵn không bị dừng/xóa.

## Ghép highlight nhiều clip (WBS 2.4, phụ thuộc PR 14)

Dashboard cho phép chọn từ hai đến 20 clip thuộc chính tài khoản, nhập số thứ tự rồi bấm `Ghép highlight`. Request kiểm tra owner từng clip; job Redis chạy queue `highlights` riêng để image cũ chỉ lắng nghe `default` không lấy nhầm job mới. Service re-check owner, ưu tiên `export_path` đã `completed`, nếu chưa có thì dùng `path` gốc, gọi FFmpeg bằng danh sách đối số và ghi file mới vào `clips/highlights/`; clip nguồn không bị đổi. Trạng thái là `queued` → `processing` → `completed` hoặc `error`, chỉ owner mới tải được file.

Các input được chuẩn hóa 1080×1920/30fps để concat; clip không audio được thêm đoạn audio im lặng đúng thời lượng, còn clip có audio được giữ và ghép AAC. Vì vậy output luôn có audio stream tương thích nhưng đoạn từ input không tiếng vẫn im lặng; không khẳng định đã nghe nếu chỉ đo bằng ffprobe/volumedetect. Mục tiêu 15–60 giây là hướng dẫn WBS, không khóa sáng tạo; MVP không tự suy đoán 1v4, Headshot hoặc độ đầy đủ event.

Kiểm tra thực tế trên image thử cổng 8007: tạo highlight test theo thứ tự `[clip video2, clip video2 không tiếng, clip video1]`, HTTP tạo trả 302, job `queued` → `processing` → `completed` khoảng 4 giây. Output `clips/highlights/3-27f179a8189c.mp4` dài `20,567s` so với tổng khoảng `20,6s`, H.264/AAC `1080×1920`; frame sheet xác nhận thứ tự hai đoạn video2 rồi video1, đoạn giữa đo `mean/max -91 dB` là im lặng. Owner tải `200 video/mp4` (9.217.472 bytes), user khác `403`; chọn một clip hoặc clip không thuộc owner bị từ chối và không tạo highlight. Đây là dữ liệu test cô lập; đã dọn row test/failed job và container 8007 sau khi kiểm tra, không dừng 8006.

Giới hạn: UI dùng số thứ tự thay vì kéo thả; các clip khác tỷ lệ vẫn pad, không tracking/crop thông minh; job dài phụ thuộc CPU/FFmpeg và queue. Queue `highlights` cần image mới của PR này; nếu chỉ chạy image cũ, job sẽ không được xử lý đúng.

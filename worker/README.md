# Worker detect

`detect.py` là detector MVP cho Free Fire. Script đọc video theo mẫu frame, OCR kill feed ở các vùng tương đối (góc phải phía trên, vùng giữa-phía trên và vùng giữa-phía dưới cho layout 16:9), dò thêm damage đỏ, biểu tượng gục và transient âm thanh, rồi chỉ xác nhận kill-feed event khi ít nhất 2/3 tín hiệu cùng thời gian. Script không suy ra 1v4, thắng round hay cắt/render video.

`cut.py` là worker WBS 1.2 nhận JSON events của detector, chấm điểm candidate và gọi FFmpeg để tạo clip xem lại. Hai script tách trách nhiệm: `detect.py` quan sát tín hiệu, còn `cut.py` không tự biến candidate `uncertain` thành sự kiện chắc chắn.

Với VOD dài, detector vẫn lấy mẫu 5 fps, nhưng chỉ chuyển frame mẫu sang ảnh và chỉ OCR damage ở frame có gợi ý icon; audio PCM được giữ ở int16 và chỉ chuyển float cho cửa sổ đang xét. Đây là tối ưu cách xử lý, không đổi quy tắc xác nhận hay bảo đảm tốc độ/độ bao phủ; VOD dài vẫn có thể mất nhiều thời gian và audio vẫn chiếm bộ nhớ theo thời lượng. Cần so sánh mốc thực tế trước khi kết luận nhanh hơn hoặc ít bỏ sót hơn.

Tùy chọn `--progress` ghi dòng `FCUT_PROGRESS` kèm JSON trên stderr; stdout vẫn là JSON kết quả. Các giai đoạn gồm đọc audio, quét và xác minh; số frame/giây tổng là ước tính theo metadata, thời gian OCR là tổng thời gian thực hiện các hàm OCR và có thể gồm tiền xử lý. Khi xác minh, detector dùng lại kết quả OCR/damage của đúng frame đã quét nếu có; hai frame lân cận vẫn được đọc riêng. Chưa đo mức tăng tốc hoặc đối chiếu kết quả trước/sau trên VOD thật.

## Preset WBS 1.3: Giật Giật

`preset.py` nhận một clip/VOD và tạo file mới bằng FFmpeg. Mặc định dùng bố cục dọc `blur`: nền mờ từ cùng video, phần gameplay chính giữ toàn bộ khung theo tỷ lệ; tương phản 1.15 (+15%), không tự zoom và không tự gán caption. WBS vẫn cho phép zoom 1.15x/caption vàng khi user chọn, nhưng zoom crop có thể che HUD ở mép; cần xem lại output trước khi dùng.

Chạy bằng Docker (thư mục output phải mới để tránh ghi đè):

```sh
docker compose run --rm worker python worker/preset.py \
  clips/cut-review-video2-perffix/clip-01-review-knock.mp4 \
  --output-dir clips/preset-giat-giat-video2 \
  --caption 'GÁNH TEAM' --no-music --no-sfx
```

Các tùy chọn `--no-zoom`, `--no-contrast`, `--no-caption`, `--no-music`, `--no-sfx` tắt từng phần; `--zoom`, `--contrast`, `--caption`, `--caption-position top|center|bottom` và `--layout blur|crop` cho phép điều chỉnh. Caption tối đa 72 ký tự, được xuống tối đa 3 dòng và fit trong vùng an toàn; vị trí mặc định là `bottom` để tránh HUD/kill feed phía trên. Caption dài hơn bị từ chối rõ ràng thay vì bị cắt im lặng. `blur` giữ toàn bộ gameplay trên nền mờ; `crop` lấp đầy khung dọc nhưng có thể mất HUD hai mép và không giả định an toàn. Clip từ `cut.py` đã là 1080x1920 với gameplay ngang nằm giữa và viền đen; để xử lý đúng chuỗi cut → preset, chỉ khi đã xác nhận input là output cut ngang hãy thêm `--remove-pad-16x9`, ví dụ:

```sh
docker compose run --rm worker python worker/preset.py \
  clips/cut-review-video2-mergefix/clip-01-review-knock.mp4 \
  --output-dir clips/preset-video2-cut-nopad-20261212 \
  --remove-pad-16x9 --no-caption --no-music --no-sfx
```

Tùy chọn này crop vùng 16:9 ở giữa theo yêu cầu rõ ràng của user; không tự bật cho video dọc thật và có thể cắt HUD nếu nguồn không phải clip ngang đã pad, nên phải xem frame trước khi dùng. Khi bỏ pad, `blur` tạo nền mờ từ gameplay ngang thật thay vì làm mờ các dải đen; không có cơ chế tự suy đoán vùng nội dung. Nhạc user được loop và trim để phủ đến hết duration clip; `--music-volume 0–2` điều chỉnh mức nhạc. SFX không loop, phát một lần tại `--sfx-at` (giây, mặc định 0) với `--sfx-volume 0–2`; thời điểm phải nằm trong `[0, duration)`. Nhạc/SFX chỉ bật khi user cung cấp đường dẫn thật, ví dụ `--music /path/nhac.mp3 --sfx /path/headshot.wav --sfx-at 2.5`; không có asset trong repository và worker không tự tạo nhạc/SFX sản phẩm. Lệnh dùng danh sách đối số subprocess, không ghép shell, từ chối input/audio không tồn tại và thư mục output đã tồn tại; lỗi ghi stderr và mã thoát khác 0, thành công trả JSON stdout.

Nếu input có audio, audio game được giữ khi không chọn asset ngoài; nếu chọn nhạc/SFX, chúng được trộn ở âm lượng thấp hơn để không che tiếng game và game audio vẫn là nguồn xác định duration. Input không có audio nhưng có nhạc sẽ loop nhạc đến hết video; input không audio chỉ có SFX được pad im lặng để output vẫn đúng duration và SFX bắt đầu tại `--sfx-at`. Caption dùng `textfile` UTF-8 tạm trong `TemporaryDirectory`, DejaVu Sans trong image Python 3.11/Tesseract/FFmpeg hiện tại và hỗ trợ dấu nháy, dấu phẩy, dấu hai chấm, `%` và tiếng Việt; không để file caption dư trong output. WBS yêu cầu caption vàng, nhạc và SFX nhưng dữ liệu workspace hiện không có tài sản âm thanh được cấp quyền, nên các lần kiểm tra fixture sine chỉ xác minh wiring audio và không phải asset sản phẩm.

Kiểm tra thủ công chính: chạy trực tiếp trên clip `cut-review-*` với và không có `--remove-pad-16x9`, xem frame đầu và frame pha gục; bản có cờ phải không còn dải đen lớn nhưng cần xác nhận HUD không bị cắt. Nguồn ngang/dọc thật với layout `blur` phải có gameplay chính dễ nhìn trên nền cùng video; không dùng cờ bỏ pad cho video dọc thật. `crop` phải kiểm tra HUD hai mép; caption chỉ xuất hiện khi user nhập và vị trí không che vùng quan trọng; zoom chỉ xảy ra khi user bật, không suy đoán thời điểm pha. Clip không audio với `--no-caption --no-music --no-sfx` phải render không có stream audio; asset nhạc ngắn phải phủ đến hết duration; SFX ngắn với `--sfx-at 3` chỉ phát một lần từ giây 3; input không audio chỉ SFX vẫn giữ duration và có audio stream; mức `--music-volume`/`--sfx-volume` thay đổi được; `--no-*` phải tắt đúng phần; đường dẫn sai, `--sfx-at` ngoài phạm vi, caption Unicode đặc biệt, output đã tồn tại và zoom crop che HUD phải được xem/kiểm tra riêng. Chưa có claim chung cho mọi tỷ lệ/bố cục hoặc chất lượng preset ngoài các clip đã xem.

## Nguồn rule và phạm vi

Rule sản phẩm được đối chiếu từ `Tong-Hop-Gon-Gang-Final.xlsx` (sheet `Tong Hop Gon Gang`, dòng 4 và 8–12) và `Phan-Tich-10-Video-Hot-Rule-Chuan.xlsx` (sheet `Rule Detect Chuan`). Hai workbook là nguồn rule đầu vào, không phải bằng chứng detector đã đạt độ chính xác; các claim thực nghiệm trong đó cần chủ dự án kiểm chứng trên VOD thật.

Phạm vi detector hiện tại:

- OCR nhận `Headshot`, `Head Reaper`, `Double`, `Triple`, `Quadra`; OCR xác nhận qua ba frame lân cận quanh candidate. `Head Reaper` là nhãn HUD được workbook quy về nhóm Headshot, nhưng vẫn giữ tên quan sát được trong JSON.
- Icon hạ gục ở giữa-phía trên (hình người trắng đang bò trên huy hiệu vàng, hiện kèm ô tiền thưởng) được nhận bằng so khớp mẫu `worker/templates/kill_icon_mask.png` (tạo từ ảnh chụp chủ dự án cung cấp) ở 8 tỉ lệ, rộng 3–8% vùng gameplay, cộng điều kiện viền vàng quanh vị trí khớp: khớp ≥ 0,65 cần ≥ 2% pixel vàng, khớp 0,57–0,65 cần ≥ 5%, quá 25% vàng bị loại. Icon tạo event `Kill` (`classification: "kill_icon_candidate"`); icon và chữ kill feed cùng là tín hiệu kill feed (chỉ tính một lần trong 2/3), nên `Kill` chỉ `confirmed` khi có thêm damage đỏ ≥ 100 hoặc tiếng headshot. Ngưỡng chỉ được hiệu chỉnh trên khoảng 70 frame của một VOD 720p (video_3), chưa phải số đo độ chính xác.
- Khi cắt, candidate chỉ có icon vẫn được giữ để xem lại, trừ trường hợp có ít nhất hai frame nhận icon nhưng không có cặp vị trí nào cách nhau tối đa 1% kích thước khung hình. Quy tắc này nhằm giảm nhầm chi tiết dịch chuyển theo cảnh; icon thật có animation hoặc layout khác cũng có thể bị bỏ sót. Candidate có bằng chứng khác không bị lọc theo điều kiện này. Ngưỡng được chọn từ một đoạn cắt nhầm đã quan sát, chưa được kiểm chứng trên nhiều VOD.
- Damage đỏ chỉ được tính là tín hiệu khi OCR chữ số trên mask đỏ đọc được giá trị từ 100 trở lên; tỷ lệ pixel đỏ chỉ là proxy tham khảo và không tính vào 2/3.
- Audio chỉ ghi transient năng lượng PCM làm proxy; vì chưa có classifier tiếng headshot, proxy này không tính vào 2/3. Video không tiếng hoặc FFmpeg không đọc được audio sẽ ghi `audio_available: false`.
- Tọa độ crop dùng tỷ lệ theo chiều rộng/cao, không dùng pixel cứng; `--layout auto` quét profile `top-right`, `center-top` và `lower-center`, có thể chọn một profile để khảo sát layout. Video landscape 1920×1080 đã phù hợp trực tiếp, còn layout khác vẫn cần chủ dự án xác nhận trước khi coi là đạt rule.
- `status: "confirmed"` chỉ là trạng thái thuật toán vượt ngưỡng heuristic của ít nhất 2 tín hiệu; không phải bằng chứng đã xác minh bằng mắt. OCR số đỏ có thể đọc nhầm HUD/số khác và audio chưa có classifier, nên mọi `confirmed` vẫn cần đối chiếu frame; chưa hỗ trợ xác nhận cặp damage+audio khi thiếu OCR.
- Không có tín hiệu đủ mạnh thì không tự thêm event; không có UI Cắt Tay trong task này nên không tự bịa fallback đó.

### Rule biểu tượng gục khác rule 2/3

Workbook yêu cầu kill-feed, damage đỏ và tiếng headshot là ba tín hiệu, trong đó tối thiểu hai tín hiệu trùng thời gian mới được xem là mốc heuristic. Biểu tượng gục là tín hiệu quan sát bổ sung để tìm candidate (đặc biệt khi video không có kill feed), không thay thế kill feed và không được tính như headshot hoặc kill. Detector chỉ ghi `Knock` ở trạng thái `uncertain`, kèm `signals.knock_icon` và `hints: ["damage_red_candidate"]`; người dùng phải xem lại frame để phân biệt knock, kill hoặc headshot.

Heuristic icon dùng tỷ lệ khung hình và tỷ lệ diện tích/kích thước thành phần trong ROI, cụm màu vàng có vùng trắng lân cận và không dùng ngưỡng pixel gốc cố định. ROI mặc định là x 25–75%, y 5–30%; giả định này phù hợp với frame video2 đã xem, chưa chứng minh cho mọi HUD/dọc/facecam. Đây chưa phải classifier icon đã gán nhãn, có thể nhầm HUD/hiệu ứng; nếu layout hoặc biểu tượng khác, kết quả phải được xem là chưa quan sát được/chưa chắc chắn.

Detector quét hình học cụm icon và hint đỏ trước bằng OpenCV; chỉ frame ứng viên mới chạy OCR layout và OCR chữ số trên mask đỏ. OCR layout gộp các ROI tương đối thành một ảnh và giới hạn kích thước ảnh theo tỷ lệ để giảm chi phí, nhưng hint chỉ là bộ lọc candidate chứ không phải bằng chứng. Có thể giảm `--sample-fps` để khảo sát nhanh hoặc chọn `--layout` khi đã biết bố cục, nhưng việc giảm mẫu có thể bỏ qua icon/overlay ngắn; đây là giới hạn vận hành chưa được benchmark tổng quát.

VOD dài được chia thành các đoạn khoảng 2 phút và quét song song bằng nhiều tiến trình; bước xác minh candidate cũng chạy song song. `--workers` mặc định là số CPU − 1 (tối đa 6), `--workers 1` chạy tuần tự. Mỗi tiến trình gọi Tesseract với `OMP_THREAD_LIMIT=1` để không tranh CPU. Kết quả và thứ tự event giữ như quét tuần tự; điểm đầu mỗi đoạn dùng seek của OpenCV nên với video VFR mốc frame có thể lệch nhẹ như bước xác minh hiện có. Mức tăng tốc phụ thuộc CPU/RAM của Docker và chưa được đo trên VOD thật. `cut.py` seek trước khi mở input (`-ss` trước `-i`) và encode `libx264 -preset veryfast`, nên mỗi clip không còn phải giải mã từ đầu VOD tới điểm cắt.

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

## Chấm điểm và cắt WBS 1.2

`cut.py` yêu cầu file JSON stdout của `detect.py`, không tự suy đoán thêm 1v4, thắng round hoặc headshot. WBS 1.2 chỉ nêu `Triple: 30` và `Headshot: 15`, nên chỉ đúng hai nhãn này ở `status: "confirmed"` mới có score số; `uncertain`, `Head Reaper`, `Double`, `Quadra`, `Knock` và nhãn khác có `score: null`, `review_required: true`. Điểm là ưu tiên xem clip, không phải xác suất hay độ chính xác; group chỉ lấy max các score hợp lệ và trả `null` nếu không có score.

Chỉ event có kill feed OCR (hoặc đã confirmed 2/3) mới tạo clip; mỗi clip có `tier`: `confirmed` (≥ 2/3 tín hiệu), `likely` (OCR đọc được trên ≥ 2 trong 3 frame t−0,1s/t/t+0,1s hoặc kèm số damage đỏ), `review` (OCR chỉ 1 frame). Candidate chỉ có icon Knock không tạo clip và được đếm trong `skipped_events` của manifest. Mỗi mốc cắt mặc định từ 3 giây trước đến 2 giây sau, kẹp vào biên duration; các mốc cách nhau dưới 3 giây được gộp (Phase1-Bo-Sung-Rule); clip ngoài khoảng 5–30 giây có `duration_warning` trong manifest. Nếu detector tìm được vùng gameplay (`observability.content_box`, khi VOD có viền đen hoặc chữ overlay của streamer), FFmpeg crop vùng đó trước; sau đó scale giữ tỷ lệ rồi pad thành `1080x1920`, nên vẫn có thể có viền đen và chưa bảo đảm khung dọc có bố cục đẹp.

Detector tìm vùng gameplay bằng trung vị độ phủ pixel sáng theo hàng/cột trên 12 frame rải đều; mọi ROI và tọa độ icon tính theo tỷ lệ của vùng này. Icon khớp lặp lại tại cùng một vị trí quá nhiều lần (trên max(20, 2 lần/phút video)) được coi là phần HUD tĩnh và bị loại, ghi trong `observability.suppressed_static_icon`. 

**Nhiều ngôn ngữ.** Rule D1 dùng 3 tín hiệu, trong đó tiếng headshot và số damage đỏ không phụ thuộc ngôn ngữ game. Detector phân tích audio theo `Audio-Nhan-Dien-Headshot.xlsx`: năng lượng mỗi 0,1s (bước 0,05s), spike khi > 2 lần trung bình 0,5s trước, bỏ dải < 300 Hz (voice chat); spike ngắn ≤ 0,25s trội dải 2500–4000 Hz là `headshot`, spike trầm 300–800 Hz dài 0,4–0,6s là `knock`; chuỗi bắn liên tiếp trong 0,5s chỉ giữ spike cuối; audio < −40 dBFS bị bỏ qua và ghi vào `audio_note`. Spike headshot gần một frame có hint đỏ tạo candidate `Headshot` (`classification: audio_candidate`); candidate chỉ `confirmed` khi có thêm số damage đỏ ≥ 100 hoặc kill feed OCR, và chỉ khi đó mới được cắt. Tín hiệu `audio` của mọi candidate là có spike headshot trong ±0,3s. Từ khóa kill feed nằm trong `worker/killfeed_terms.json` (đặt `FCUT_KILLFEED_TERMS` để dùng file khác): thêm cụm từ của ngôn ngữ khác vào đúng nhãn, viết có hay không dấu đều khớp vì OCR đã bỏ dấu. Tesseract trong image chỉ có gói tiếng Anh nên chữ không phải Latin chưa đọc được; khi đó chỉ còn cặp tiếng headshot + damage đỏ. Double/Triple/Quadra vẫn cần từ khóa kill feed. Các ngưỡng trên là heuristic chưa được đo trên VOD thật. Mỗi output nằm trong thư mục mới, có `manifest.json` ghi mốc, điểm, evidence, status và `review_required`; worker từ chối thư mục đã tồn tại để không ghi đè clip cũ.

Nếu JSON detector có trường `video`, `cut.py` so sánh đường dẫn đã resolve (kể cả symlink/đường dẫn tương đương) với input trước khi tạo output; mismatch báo lỗi rõ và không cắt. JSON không có trường này vẫn được chấp nhận để tương thích các file events thủ công.

Ví dụ Docker (chạy detector trước, lưu JSON tạm ngoài Git):

```sh
mkdir -p /tmp/fcut-events /tmp/fcut-cut-results
docker compose run --rm -v /tmp/fcut-events:/tmp/events worker \
  python worker/detect.py uploads/video1.mp4 > /tmp/fcut-events/video1.json
docker compose run --rm -v /tmp/fcut-events:/tmp/events worker \
  python worker/cut.py uploads/video1.mp4 \
  --events-json /tmp/events/video1.json \
  --output-dir clips/cut-review-video1
```

Lệnh tương tự dùng `video2.mp4`; output nên dùng thư mục tên khác. JSON kết quả in trên stdout, lỗi in stderr và mã thoát 1; JSON detector sai/thiếu file hoặc FFmpeg thất bại không bị che giấu. Không stage `uploads/`, `/tmp` hay clip runtime vào Git.

### Kết quả chạy thực WBS 1.2 bằng Docker

Đã chạy detector rồi `cut.py` trên hai VOD được giao; đây là kết quả kiểm tra thực, không phải test suite và không phải claim tổng quát:

- `video1.mp4` (duration đọc được 67,5s): 4 clip trong `clips/cut-review-video1-mergefix/`, các khoảng 21.2–27.2s, 35.2–40.4s, 52.0–57.0s và 62.4–67.5s. Các clip đều `1080x1920`; ba nhóm đầu có score `null`, nhóm cuối có score `15` từ Headshot `confirmed` theo heuristic OCR+damage nhưng vẫn `review_required` vì cùng nhóm có Knock uncertain.
- `video2.mp4` (duration đọc được 58,7s): sau khi áp dụng rule khoảng cách timestamp, output mới có 5 clip trong `clips/cut-review-video2-mergefix/`: 4.2–12.0s (gộp 7.2/10.0 vì cách 2.8s), 12.0–17.0s (mốc 15.0 riêng), 35.8–40.8s, 41.6–46.6s và 53.0–58.7s (gộp 56.0/57.0). Các clip đều `1080x1920`, score đều `null`; clip đầu giữ pha 7–8s, nhưng candidate vẫn `uncertain`.
- `manifest.json` trong mỗi thư mục giữ mốc, score (hoặc `null`), evidence và `review_required`; clip runtime không thuộc Git. Scale + pad tạo viền đen trên nguồn ngang 16:9 để giữ toàn khung hình, chưa phải crop dọc an toàn.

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

`observed_at_seconds` là thời điểm frame đầu tiên thấy candidate. `signals.ocr.frames` giữ text/nhãn của ba frame OCR; `signals.damage_red.frames` giữ từng frame, các chữ số đọc được và `red_ratio_proxy`; `signals.audio` giữ tình trạng audio và proxy transient. Dedup theo khoảng gián đoạn: mọi lần thấy cùng nhãn đều cập nhật mốc cuối, nên overlay liên tục quá 1,5 giây không tự tách thành event mới; chỉ tạo mốc mới sau khi không thấy nhãn ít nhất 1,5 giây. Nếu chỉ có một tín hiệu đã xác minh, record có `status: "uncertain"`; `confirmed` vẫn cần đối chiếu frame và không có nghĩa task nhận diện đã hoàn tất. Lỗi tham số/file đầu vào trả mã 2; lỗi đọc video/OCR trả mã 1 và chẩn đoán ở stderr.

## Kết quả kiểm tra `video1.mp4` trước khi đổi rule

Lần chạy Docker trước đây trên video dài khoảng 67,5 giây chỉ trả `events=[]` vì crop cũ x=55–100%, y=0–35% bỏ sót kill feed thực tế ở khoảng x=20–85%, y=60–90% của video 1920×1080. Khi chạy bản trước, 55.0s và 57.4s là ví dụ overlay liên tục bị tách do dedup chỉ cập nhật mốc khi tạo event; bản hiện tại gộp theo lần thấy nhãn liên tiếp và lần chạy lại trả các mốc 24.2s, 38.4s, 55.0s, 66.0s. Các kết quả video1 chỉ là candidate/heuristic cần đối chiếu frame, không phải claim độ chính xác trên 3 VOD.

### Kết quả kiểm tra `video2.mp4`

Trước heuristic knock, detector trả duy nhất candidate `Head Reaper` tại 57.0s (1024×576, khoảng 58,7 giây); OCR số đỏ không đọc được cụm damage mờ ở 7–8s nên không tạo Knock. Sau khi chỉ dùng cụm đỏ có hình dạng tương đối như một hint candidate (không phải damage evidence), thêm vị trí icon tương đối để loại cụm HUD/lan can; lần chạy Docker được ủy quyền trả các Knock candidate `uncertain` tại 7.2s, 10.0s, 15.0s, 38.8s, 44.6s, 56.0s và Head Reaper `uncertain` tại 57.0s. Đây là kết quả chạy thật trên video2, không phải claim độ chính xác chung.

Đối chiếu frame thật cho thấy 7.0–8.0s có số đỏ và biểu tượng người gục trắng/vàng ở giữa-phía trên; các mốc 10.0s, 15.0s, 38.8s, 44.6s và 56.0s cũng hiện icon/đỏ tương tự, nhưng không thể từ đó xác định headshot, kill hoặc phe. Một mốc từng bị heuristic cũ kéo ra là khoảng 29.6s không có icon trong frame xem lại; bộ lọc vị trí tương đối hiện không còn trả mốc này, nhưng các Knock còn lại vẫn phải xem là chưa chắc chắn.

### Rà toàn bộ hai VOD và giới hạn bỏ sót

Trong lần rà được ủy quyền, frame 1 giây và các frame lân cận được đối chiếu với event JSON (đây là kiểm tra thủ công, không phải test suite). Với `video1.mp4`, frame khoảng 3.0–3.2s có icon gục trung tâm và dòng kill feed đọc được bằng mắt là `knocked down`; frame khoảng 14.3–15.0s có icon gục và số đỏ. Các pha này không có trong danh sách detector cũ (OCR không nhận ổn định dòng chữ và icon chỉ xuất hiện ngắn), nên phải ghi là pha knock quan sát được nhưng detector bỏ sót, không đổi thành Headshot/Kill. Các mốc 24.2/25.2, 38.2/38.4, 55.0 và 65.4/66.0 có candidate tương ứng; những mốc đó vẫn cần xem frame vì phần lớn là uncertain.

Với `video2.mp4`, rà các khoảng 0–58.7s và xem kỹ 7–8s, 10s, 15s, 38–39s, 44–45s, 56–57s: icon gục/số đỏ quan sát được trùng các Knock candidate hiện có, còn Head Reaper 57.0 vẫn chỉ là OCR uncertain. Không có bằng chứng đủ để khẳng định Headshot, kill, phe hoặc audio ở các mốc này; cũng không dùng ảnh 1 giây để tuyên bố không còn pha ngắn nào khác. Cắt thiếu đầu/cuối và gộp clip là vấn đề khác với detector bỏ sót: khi rà cut, cần đối chiếu từng `start_seconds`/`end_seconds` trong manifest với VOD.

Detector hiện chỉ thêm pattern OCR `Knock`/`knocked down` dưới dạng candidate uncertain và giữ rule icon + hint damage; pattern OCR không phải xác nhận kill. Do chưa có classifier icon/âm thanh và OCR dòng kill feed phụ thuộc bố cục, hai pha video1 nêu trên vẫn có thể bị bỏ sót ở sample-fps thấp; tăng `--sample-fps` chỉ là cách khảo sát tốn CPU hơn, không phải bảo đảm tổng quát. Không claim detector đã bao phủ toàn bộ pha của hai VOD hay các VOD khác.

Đối chiếu frame video1 cho thấy icon trắng trên nền cam lớn ở khoảng 2.4–3.1s và 14.4s, khác màu vàng của một số frame video2. Heuristic vàng hiện tại không bắt ổn định hai frame này; thử mở rộng theo silhouette trắng/cam tạo candidate nhầm ở các frame âm tính khoảng 6.3s và 9.9s (HUD/hiệu ứng), nên không đưa nhánh màu cam đó vào detector khi chưa có đặc trưng phân biệt đáng tin. Candidate-first chỉ giảm số lần OCR, không giải quyết việc nhận dạng icon trắng và không được dùng để tuyên bố đã đủ pha.

Lượt rerun full trước tối ưu cho video1 bằng Docker đã chạy hơn 34 phút do mỗi frame gọi nhiều lần Tesseract; stdout chưa tạo JSON hợp lệ nên không dùng lượt dở dang làm bằng chứng. Detector hiện gộp ba ROI vào một ảnh OCR và giới hạn chiều rộng ảnh OCR (vẫn giữ các ROI tương đối và OCR số đỏ riêng); clip kiểm tra 0–18s chạy sample-fps 5 trong 26,7s, còn full video1/video2 lần lượt 107,3s/70,2s. Các thư mục `clips/cut-review-*-perffix/` là output mới của lượt đã hoàn tất; thời gian này là đo thực tế trên môi trường Docker hiện tại, không phải cam kết cho mọi máy.

Kết quả JSON/cut sau tối ưu vẫn không chứng minh bao phủ toàn bộ: video1 trả Knock 25.2, 38.2, 65.4 và Headshot OCR uncertain 38.6, 55.2, 57.6, 65.4; pha knock quan sát bằng mắt khoảng 3.0–3.2s và 14.3–15.0s vẫn bị bỏ sót. Video2 trả Knock 7.2, 10.0, 15.0, 38.8, 44.6, 56.0 và Head Reaper OCR uncertain 57.4; các mốc 7–8s được giữ trong clip `clips/cut-review-video2-perffix/clip-01-review-knock.mp4`. Tất cả score là `null`/`review_required`, không suy ra Headshot/Kill/audio/1v4.

## Case kiểm tra thủ công (chủ dự án chạy)

1. VOD có tiếng và có Headshot: chạy Docker, kiểm tra mỗi event có `signals.ocr.frames` gồm ba frame; không coi audio transient hoặc màu đỏ đơn thuần là bằng chứng, chỉ xem `confirmed` là vượt ngưỡng heuristic và đối chiếu frame trước khi dùng.
2. VOD không tiếng nhưng có OCR + damage-number OCR: mong đợi `audio_available: false`; cặp damage+audio khi thiếu OCR chưa được hỗ trợ, và thiếu audio không được coi là audio có.
3. Candidate chỉ có OCR hoặc tín hiệu không trùng thời gian: mong đợi record `uncertain`, không tuyên bố kill đã xác minh và không suy ra 1v4/thắng round.
4. Một overlay kéo dài hơn 1,5 giây: mong đợi một record duy nhất; hai overlay cùng nhãn cách nhau ít nhất 1,5 giây: mong đợi hai mốc riêng.
5. VOD có Double/Triple/Quadra: kiểm tra nhãn đúng trong OCR frames; Quadra chỉ là nhãn OCR quan sát được, không tự suy ra thắng round.
6. Sai đường dẫn, video không đọc được frame đầu tiên hoặc `--sample-fps 0`: mong đợi stderr và mã thoát khác 0, stdout không chứa JSON kết quả.
7. Đọc bằng chứng: dùng `observed_at_seconds`/`frame` để tìm frame tương ứng, xem `signals.ocr.frames`, `signals.damage_red.frames`, `red_ratio_proxy`, `peak_ratio`, `audio_available`; không coi claim trong workbook là kết quả chạy thật. Ba frame OCR là ba frame được đọc quanh candidate; ba lần OCR không đọc được chữ không đồng nghĩa có ba frame nhìn thấy chữ, và không tự kích hoạt Cắt Tay.
8. Pha có icon hạ gục: mong đợi `event: "Kill"`, `classification: "kill_icon_candidate"`; `status: "confirmed"` chỉ khi kèm damage đỏ ≥ 100 hoặc tiếng headshot, còn lại `uncertain` và không tạo clip. Kiểm tra `signals.kill_icon.frames` (score, yellow_ratio), `signals.damage_red` và `hints`. `damage_red_visual_hint` chỉ là cụm màu/hình dạng để không bỏ sót pha, không phải damage OCR và không được coi là bằng chứng chắc chắn. Nếu không thấy đủ icon và OCR số, không tạo kết quả giả.
9. Video2 576p: dùng frame quanh 7–8s để kiểm tra icon và số đỏ ở tỷ lệ ROI, sau đó chủ dự án tự chạy detector; mong đợi candidate (nếu có) vẫn `uncertain`, không dùng kết quả đó để khẳng định Headshot/Kill. Dùng bản sao cùng nội dung đã resize 1080p và một bản dọc để kiểm tra rằng JSON chỉ thay đổi theo bằng chứng quan sát được, không vì ngưỡng pixel gốc; nếu icon bị crop/đổi vị trí thì ghi `chưa quan sát được` và không coi là lỗi đã giải quyết.
10. WBS 1.2: lấy JSON detector, chạy `cut.py` với `--output-dir` mới; kiểm tra `manifest.json`, thời lượng clip không vượt duration nguồn, khoảng mặc định 3s trước/2s sau và chỉ các mốc cách dưới 3s mới thành một clip. Kiểm tra clip `review` vẫn giữ status/evidence uncertain, độ phân giải 1080×1920 và kill feed không bị crop; không coi điểm là xác suất.
11. JSON detector có `video` khác input: mong đợi stderr báo `events JSON thuộc video khác`, mã thoát khác 0 và không tạo thư mục output; đường dẫn tương đương sau resolve/symlink vẫn được chấp nhận. Kiểm tra `Quadra`, `Head Reaper`, `Double`, `Knock` hoặc event uncertain có `score: null`; group chỉ có các event này cũng có score `null`.

Chưa kiểm chứng detector trên 3 VOD và chưa có claim tổng quát cho VOD khác; audio transient và red pixel ratio chỉ là proxy, OCR số đỏ có thể nhầm HUD/số khác, icon/visual hint heuristic chưa phải classifier và chưa hỗ trợ đầy đủ rule 2/3 hoặc cặp damage+audio thiếu OCR. Mỗi frame mẫu vẫn chạy nhiều OCR nên VOD dài tốn thời gian/CPU; lần chạy video2 này khoảng 1:57 theo log chủ dự án, chưa có benchmark hay cache. Chủ dự án cần xác nhận các frame thật; không có fallback Cắt Tay trong worker hiện tại vì chưa có UI cho chức năng đó.

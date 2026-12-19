<?php

namespace App\Http\Controllers;

use App\Models\Combo;
use App\Models\KhachHang;
use App\Models\NhanVien;
use App\Models\Phim;
use App\Models\PhongChieu;
use App\Models\RapChieu;
use App\Models\SuatChieu;
use App\Models\ThamSo;
use App\Models\Voucher;
use App\Repositories\BangGiaKhuyenMaiRepository;
use App\Repositories\DonHangVeRepository;
use App\Repositories\KhachHangRepository;
use App\Repositories\PhimRepository;
use App\Repositories\PhongGheRepository;
use App\Repositories\SuatChieuRepository;
use App\Services\CinemaAdminService;
use App\Services\OperationsService;
use App\Services\PayosService;
use App\Support\CgvFormat;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Throwable;

/**
 * Tầng giao tiếp / điều phối (PL / Controller): Quản trị & Báo cáo (03 QUẢN TRỊ).
 */
class AdminController extends Controller
{
    public function __construct(
        private PhimRepository $phimRepo,
        private PhongGheRepository $roomRepo,
        private SuatChieuRepository $showtimeRepo,
        private DonHangVeRepository $orderRepo,
        private BangGiaKhuyenMaiRepository $pricingRepo,
        private KhachHangRepository $customerRepo,
        private CinemaAdminService $adminService,
        private OperationsService $opsService,
        private PayosService $payosService,
    ) {}

    public function movies(Request $request): View
    {
        $search = $request->input('q');
        $statusFilter = $request->input('status', 'Đang chiếu');
        $formatFilter = $request->input('format', 'Tất cả định dạng');

        $movies = $this->phimRepo->filter($search, $statusFilter, $formatFilter);
        $allMovies = $this->phimRepo->allOrdered();
        $selectedMovie = $allMovies->firstWhere('ma_phim', $request->input('movie'))
            ?? $movies->first()
            ?? $allMovies->first();

        $rooms = $this->roomRepo->allRooms();
        $cinemas = $this->roomRepo->allCinemas();
        $showtimes = $this->showtimeRepo->allWithRelations();
        $cinemaFilter = (string) $request->input('cinema', 'ALL');
        $showStatusFilter = (string) $request->input('sched_status_filter', 'ALL');
        $schedMovieFilter = (string) $request->input('sched_movie_filter', 'ALL');
        $schedDateFilter = (string) $request->input('sched_date_filter', 'ALL');
        $schedRoomFilter = (string) $request->input('sched_room_filter', 'ALL');
        $schedSearch = trim((string) $request->input('sched_q', ''));

        $scheduleDates = $showtimes
            ->map(fn ($st) => $st->ngay_chieu?->format('Y-m-d'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        $scheduleRows = $showtimes->sortByDesc(fn ($st) => [
            $st->created_at?->timestamp ?? 0,
            $st->bat_dau?->timestamp ?? 0,
        ])->values();
        $selectedSchedule = $showtimes->firstWhere('ma_suat', $request->input('schedule')) ?? $scheduleRows->first();
        $selectedScheduleId = $selectedSchedule?->ma_suat;

        return view('admin.movies', [
            'movies' => $movies,
            'allMovies' => $allMovies,
            'selectedMovie' => $selectedMovie,
            'cinemas' => $cinemas,
            'cinemaFilter' => $cinemaFilter,
            'showStatusFilter' => $showStatusFilter,
            'schedMovieFilter' => $schedMovieFilter,
            'schedDateFilter' => $schedDateFilter,
            'schedRoomFilter' => $schedRoomFilter,
            'schedSearch' => $schedSearch,
            'scheduleDates' => $scheduleDates,
            'rooms' => $rooms,
            'scheduleRows' => $scheduleRows,
            'selectedSchedule' => $selectedSchedule,
            'selectedScheduleId' => $selectedScheduleId,
            'search' => $search ?? '',
            'statusFilter' => $statusFilter,
            'formatFilter' => $formatFilter,
            'pinnedHeroCode' => strtoupper(trim(ThamSo::strValue('HERO_PINNED_MOVIE', 'AUTO'))),
            'autoClassifyEnabled' => Phim::isAutoClassifyEnabled(),
            'conflictStatus' => session('schedule_check'),
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }

    public function submitMovies(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action', 'save_movie');

        if ($action === 'toggle_auto_classify_movies') {
            $next = ! Phim::isAutoClassifyEnabled();
            ThamSo::setValue(
                'AUTO_CLASSIFY_MOVIES',
                $next ? '1' : '0',
                'Tự phân loại phim theo ngày khởi chiếu',
                'Tắt (0) = dùng trạng thái thủ công; Bật (1) = tự phân loại Đang chiếu / Sắp chiếu theo ngày khởi chiếu'
            );
            $updated = $next ? $this->adminService->syncMovieAutoStatuses() : 0;

            $todayLabel = now('Asia/Ho_Chi_Minh')->format('d/m/Y');

            return redirect()->route('admin.movies', array_filter([
                'movie' => $request->input('movie'),
                'q' => $request->input('q'),
                'status' => $request->input('status', 'Đang chiếu'),
                'format' => $request->input('format'),
            ], fn ($v) => $v !== null && $v !== ''))
                ->with(
                    $next ? 'toast_success' : 'toast_info',
                    $next
                        ? ($updated > 0
                            ? "Đã bật tự phân loại theo ngày ({$todayLabel}) — đã cập nhật {$updated} phim."
                            : "Đã bật tự phân loại theo ngày ({$todayLabel}): tất cả phim hiện tại đã khớp ngày khởi chiếu.")
                        : 'Đã tắt tự phân loại phim — dùng trạng thái chỉ định thủ công.'
                );
        }

        if ($action === 'toggle_movie_auto_exclude') {
            $maPhim = (string) $request->input('ma_phim');
            $mv = Phim::findOrFail($maPhim);
            $nextExclude = ! (bool) $mv->loai_bo_tu_phan_loai;
            $updates = ['loai_bo_tu_phan_loai' => $nextExclude];
            if (! $nextExclude && Phim::isAutoClassifyEnabled()) {
                $updates['trang_thai'] = $mv->computeStatusByReleaseDate();
            }
            $mv->update($updates);

            return redirect()->route('admin.movies', array_filter([
                'movie' => $maPhim,
                'q' => $request->input('q'),
                'status' => $request->input('status', 'Đang chiếu'),
                'format' => $request->input('format'),
            ], fn ($v) => $v !== null && $v !== ''))
                ->with(
                    $nextExclude ? 'toast_info' : 'toast_success',
                    $nextExclude
                        ? "Đã loại bỏ {$mv->ten_phim} khỏi tự phân loại — giữ trạng thái chỉ định riêng."
                        : "Đã đưa {$mv->ten_phim} về chế độ tự phân loại theo ngày khởi chiếu."
                );
        }

        if ($action === 'add_movie') {
            $code = $this->adminService->nextMovieCode();
            $mv = $this->adminService->saveMovie([
                'ma_phim' => $code,
                'ten_phim' => trim((string) $request->input('ten_phim', '')) ?: ('Phim mới '.$code),
                'the_loai' => $request->input('the_loai', 'Tâm lý, Hành động'),
                'thoi_luong' => $request->input('thoi_luong', 120),
                'nhan_do_tuoi' => $request->input('nhan_do_tuoi', 'T16'),
                'ngon_ngu' => $request->input('ngon_ngu', 'Phụ đề Tiếng Việt'),
                'ngay_khoi_chieu' => $request->input('ngay_khoi_chieu', now('Asia/Ho_Chi_Minh')->format('Y-m-d')),
                'dinh_dang_ho_tro' => $request->input('dinh_dang_ho_tro', ['2D Phụ đề', '3D', 'IMAX', '4DX']),
                'trailer_url' => $request->input('trailer_url'),
                'trang_thai' => $request->input('trang_thai', 'Đang chiếu'),
            ]);

            return redirect()->route('admin.movies', ['movie' => $mv->ma_phim, 'status' => 'Tất cả'])
                ->with('toast_success', "Đã thêm phim mới {$mv->ma_phim} ({$mv->ten_phim})");
        }

        if ($action === 'delete_movie') {
            if (Phim::count() <= 1) {
                return back()->with('toast_error', 'Cần giữ lại ít nhất 1 phim trong danh mục.');
            }
            $maPhim = (string) $request->input('ma_phim');
            $this->phimRepo->deleteById($maPhim);

            return redirect()->route('admin.movies')->with('toast_success', "Đã xóa phim {$maPhim}");
        }

        if ($action === 'check_schedule') {
            $check = $this->adminService->validateSchedule(
                (string) $request->input('sched_movie', 'PH01'),
                (string) $request->input('sched_room', 'P03'),
                (string) $request->input('sched_date', '30/11/2026'),
                (string) $request->input('sched_time', '19:45'),
                $request->filled('edit_ma_suat') ? (string) $request->input('edit_ma_suat') : null
            );

            $resp = back()->withInput()->with('schedule_check', ['ok' => $check['ok'], 'message' => $check['message']]);

            return $check['ok']
                ? $resp->with('toast_success', $check['message'])
                : $resp->with('active_modal', 'schedule-conflict')->with('toast_warning', $check['message']);
        }

        if ($action === 'publish_schedule') {
            try {
                $suat = $this->adminService->publishShowtime(
                    (string) $request->input('sched_movie', 'PH01'),
                    (string) $request->input('sched_room', 'P03'),
                    (string) $request->input('sched_date', '30/11/2026'),
                    (string) $request->input('sched_time', '22:15'),
                    $request->input('sched_format'),
                    (string) $request->input('sched_status', 'Mở bán')
                );

                return redirect()->route('admin.movies', ['movie' => $suat->ma_phim, 'schedule' => $suat->ma_suat])
                    ->with('schedule_check', ['ok' => true, 'message' => '✓ Đã công bố '.$suat->ma_suat.' ('.$suat->trang_thai.')'])
                    ->with('toast_success', "Đã lập lịch {$suat->ma_suat} ({$suat->bat_dau->format('H:i d/m')} · {$suat->trang_thai})");
            } catch (Throwable $e) {
                return back()->withInput()
                    ->with('schedule_check', ['ok' => false, 'message' => $e->getMessage()])
                    ->with('active_modal', 'schedule-conflict');
            }
        }

        if ($action === 'update_schedule') {
            if ($request->filled('edit_ma_suat')) {
                try {
                    $maSuat = (string) $request->input('edit_ma_suat');
                    $suat = $this->adminService->updateShowtime(
                        $maSuat,
                        (string) $request->input('sched_movie', 'PH01'),
                        (string) $request->input('sched_room', 'P03'),
                        (string) $request->input('sched_date', now('Asia/Ho_Chi_Minh')->format('d/m/Y')),
                        (string) $request->input('sched_time', '22:15'),
                        $request->input('sched_format'),
                        (string) $request->input('sched_status', 'Mở bán')
                    );

                    return redirect()->route('admin.movies', ['movie' => $suat->ma_phim, 'schedule' => $suat->ma_suat])
                        ->with('toast_success', "Đã cập nhật suất {$suat->ma_suat} ({$suat->trang_thai}).");
                } catch (Throwable $e) {
                    return back()->withInput()
                        ->with('schedule_check', ['ok' => false, 'message' => $e->getMessage()])
                        ->with('active_modal', 'schedule-conflict');
                }
            }

            $maSuat = (string) $request->input('ma_suat');
            $suat = SuatChieu::find($maSuat);
            if (! $suat) {
                return back()->with('toast_error', 'Không tìm thấy suất chiếu cần cập nhật.');
            }
            $price = (int) preg_replace('/\D/', '', (string) $request->input('sched_price', (string) $suat->gia_co_ban)) ?: (int) $suat->gia_co_ban;
            $suat->update([
                'dinh_dang_chieu' => (string) $request->input('sched_format', $suat->dinh_dang_chieu),
                'gia_co_ban' => $price,
                'trang_thai' => (string) $request->input('sched_status', $suat->trang_thai),
            ]);

            return redirect()->route('admin.movies', ['movie' => $suat->ma_phim, 'schedule' => $suat->ma_suat])
                ->with('toast_success', "Đã cập nhật suất chiếu {$suat->ma_suat}.");
        }

        if ($action === 'toggle_showtime_status') {
            $maSuat = (string) $request->input('ma_suat');
            $suat = SuatChieu::findOrFail($maSuat);
            $nextStatus = $suat->trang_thai === 'Mở bán' ? 'Ngừng mở bán' : 'Mở bán';
            $this->showtimeRepo->updateShowtime($maSuat, ['trang_thai' => $nextStatus]);

            return redirect()->route('admin.movies', ['movie' => $suat->ma_phim, 'schedule' => $suat->ma_suat])
                ->with('toast_success', "Đã chuyển trạng thái suất {$maSuat} sang «{$nextStatus}».");
        }

        if ($action === 'delete_schedule') {
            $maSuat = (string) $request->input('ma_suat');
            $suat = SuatChieu::find($maSuat);
            $res = $this->showtimeRepo->deleteShowtime($maSuat);

            return redirect()->route('admin.movies', ['movie' => $suat?->ma_phim ?? $request->input('sched_movie')])
                ->with($res['ok'] ? 'toast_warning' : 'toast_error', $res['message']);
        }

        if ($action === 'pin_hero_movie' || $action === 'unpin_hero_movie') {
            $maPhim = (string) $request->input('ma_phim');
            $next = $action === 'unpin_hero_movie' ? 'AUTO' : ($maPhim ?: 'AUTO');
            ThamSo::setValue('HERO_PINNED_MOVIE', $next, 'Phim ghim đứng đầu Hero trang chủ');

            return redirect()->route('admin.movies', ['movie' => $maPhim])
                ->with(
                    $next === 'AUTO' ? 'toast_info' : 'toast_success',
                    $next === 'AUTO'
                        ? 'Đã bỏ ghim phim đầu Hero — quay về thứ tự mặc định.'
                        : "Đã ghim phim {$next} đứng đầu Hero trang chủ (Slide 01)."
                );
        }

        if ($action === 'remove_trailer_video') {
            $maPhim = (string) $request->input('ma_phim');
            $existing = Phim::find($maPhim);
            if ($existing) {
                $this->deleteLocalVideoAssets($existing->trailer_url);
                $existing->update(['trailer_url' => null, 'hero_media_mode' => 'image']);
            }

            return redirect()->route('admin.movies', ['movie' => $maPhim])
                ->with('toast_warning', 'Đã xóa video nền và chuyển lại sang ảnh nền phim.');
        }

        $payload = $request->only([
            'ma_phim', 'ten_phim', 'tagline', 'tom_tat', 'the_loai', 'thoi_luong',
            'nhan_do_tuoi', 'ngon_ngu', 'ngay_khoi_chieu', 'dao_dien', 'dien_vien',
            'poster', 'hero', 'trang_thai', 'loai_bo_tu_phan_loai', 'hero_media_mode', 'trailer_url',
        ]);
        if ($request->has('dinh_dang_ho_tro')) {
            $rawFormats = $request->input('dinh_dang_ho_tro');
            $payload['dinh_dang_ho_tro'] = is_string($rawFormats)
                ? array_values(array_filter(array_map('trim', explode(',', $rawFormats))))
                : (array) $rawFormats;
        }

        $existingMovie = ! empty($payload['ma_phim']) ? Phim::find($payload['ma_phim']) : null;
        $requestedVideoWithoutFile = ($payload['hero_media_mode'] ?? 'image') === 'video'
            && ! $request->hasFile('trailer_file')
            && empty($existingMovie?->trailer_url)
            && empty($payload['trailer_url']);

        $movieCodeSlug = preg_replace('/[^a-z0-9_-]/', '', strtolower((string) ($payload['ma_phim'] ?: 'movie'))) ?: 'movie';
        if ($uploadedPoster = $this->storeUploadedImage($request->file('poster_file'), $movieCodeSlug.'-poster')) {
            $payload['poster'] = $uploadedPoster;
        }
        if ($uploadedHero = $this->storeUploadedImage($request->file('hero_file'), $movieCodeSlug.'-hero')) {
            $payload['hero'] = $uploadedHero;
        }

        if ($request->hasFile('trailer_file')) {
            $file = $request->file('trailer_file');
            if (! $file->isValid()) {
                return back()->with('toast_error', 'Tải video thất bại (vượt quá giới hạn upload PHP '.ini_get('upload_max_filesize').'). Hãy khởi động qua run-cgv-web.bat hoặc chọn video nhỏ hơn.');
            }
            $ext = strtolower((string) $file->getClientOriginalExtension());
            if (! in_array($ext, ['mp4', 'webm', 'ogg'], true)) {
                return back()->with('toast_error', 'Chỉ hỗ trợ video gốc định dạng .mp4, .webm hoặc .ogg.');
            }

            $targetDir = public_path('videos');
            if (! is_dir($targetDir)) {
                mkdir($targetDir, 0755, true);
            }

            $this->deleteLocalVideoAssets($existingMovie?->trailer_url);

            $base = $movieCodeSlug.'-'.time();
            $filename = $base.'.'.$ext;
            $file->move($targetDir, $filename);
            $payload['trailer_url'] = '/videos/'.$filename;
            $payload['hero_media_mode'] = 'video';

            $posterData = (string) $request->input('trailer_poster_data', '');
            if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/', $posterData, $pm)) {
                $binary = base64_decode($pm[2], true);
                if ($binary !== false && strlen($binary) > 0 && strlen($binary) <= 3 * 1024 * 1024) {
                    file_put_contents($targetDir.DIRECTORY_SEPARATOR.$base.'-poster.jpg', $binary);
                }
            }
        }
        $mv = $this->adminService->saveMovie($payload);

        $msg = $requestedVideoWithoutFile
            ? "Đã lưu {$mv->ten_phim} (tạm giữ Ảnh nền vì chưa tải file video gốc)."
            : "Đã lưu hồ sơ phim {$mv->ten_phim}.";

        return redirect()->route('admin.movies', ['movie' => $mv->ma_phim, 'status' => 'Tất cả'])
            ->with($requestedVideoWithoutFile ? 'toast_warning' : 'toast_success', $msg);
    }

    private function storeUploadedImage(?UploadedFile $file, string $prefix): ?string
    {
        if (! $file || ! $file->isValid()) {
            return null;
        }
        $ext = strtolower((string) $file->getClientOriginalExtension());
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif'], true)) {
            return null;
        }
        $targetDir = public_path('images/uploads');
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }
        $name = $prefix.'-'.time().'.'.$ext;
        $file->move($targetDir, $name);

        return '/images/uploads/'.$name;
    }

    private function deleteLocalVideoAssets(?string $trailerUrl): void
    {
        if (! $trailerUrl || ! str_starts_with($trailerUrl, '/videos/')) {
            return;
        }
        $rel = ltrim($trailerUrl, '/');
        $videoPath = public_path($rel);
        if (is_file($videoPath)) {
            @unlink($videoPath);
        }
        $posterRel = preg_replace('/\.(mp4|webm|ogg)(\?.*)?$/i', '-poster.jpg', $rel);
        if ($posterRel && is_file(public_path($posterRel))) {
            @unlink(public_path($posterRel));
        }
    }

    public function rooms(Request $request): View
    {
        $search = $request->input('q');
        $cinemaFilter = (string) $request->input('cinema', 'ALL');
        $cinemas = $this->roomRepo->allCinemas();
        $rooms = $this->roomRepo->allRooms($search, $cinemaFilter);
        $activeRoom = $rooms->firstWhere('ma_phong', $request->input('room'))
            ?? $rooms->firstWhere('ma_phong', 'P03')
            ?? $rooms->first();
        $activeCinema = $cinemas->firstWhere('ma_rap', $cinemaFilter !== 'ALL' ? $cinemaFilter : $activeRoom?->ma_rap)
            ?? $cinemas->first();

        $seatMap = [];
        if ($activeRoom) {
            foreach ($activeRoom->ghes as $g) {
                $seatMap[$g->hang_ghe.$g->so_thu_tu] = [
                    'type' => $g->loai_ghe,
                    'status' => $g->trang_thai,
                ];
            }
        }

        return view('admin.rooms', [
            'cinemas' => $cinemas,
            'cinemaFilter' => $cinemaFilter,
            'activeCinema' => $activeCinema,
            'rooms' => $rooms,
            'room' => $activeRoom,
            'seatMap' => $seatMap,
            'roomSearch' => $search ?? '',
            'brush' => session('room_brush', 'vip'),
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }

    public function submitRooms(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action', 'save_room');
        if (in_array($action, ['save_cinema', 'add_cinema', 'delete_cinema'], true)) {
            return $this->handleCinemaAction($request, 'admin.rooms');
        }

        $maPhong = (string) $request->input('ma_phong', 'P03');
        $cinemaFilter = (string) $request->input('cinema_filter', 'ALL');
        $routeBase = array_filter(['room' => $maPhong, 'cinema' => $cinemaFilter !== 'ALL' ? $cinemaFilter : null]);

        if ($action === 'save_cinema' || $action === 'add_cinema') {
            $cinema = $this->adminService->saveCinema([
                'ma_rap' => $action === 'add_cinema' ? '' : $request->input('ma_rap'),
                'ten_rap' => $request->input('ten_rap', 'CGV Rạp Mới'),
                'thanh_pho' => $request->input('thanh_pho', 'TP. Hồ Chí Minh'),
                'dia_chi' => $request->input('dia_chi', 'Đang cập nhật địa chỉ'),
                'so_dien_thoai' => $request->input('so_dien_thoai', '19006017'),
                'phu_thu_rap' => (int) $request->input('phu_thu_rap', 0),
            ]);

            return redirect()->route('admin.rooms', ['cinema' => $cinema->ma_rap])
                ->with('toast_success', "Đã lưu thông tin rạp {$cinema->ten_rap} ({$cinema->ma_rap}).");
        }

        if ($action === 'paint_seat') {
            $brush = (string) $request->input('brush', 'vip');
            session(['room_brush' => $brush]);
            $this->adminService->paintSeat($maPhong, (string) $request->input('seat_code'), $brush);

            return redirect()->route('admin.rooms', $routeBase);
        }

        if ($action === 'resize_grid' || $action === 'reset_grid') {
            $rows = $action === 'reset_grid' ? 10 : (int) $request->input('so_hang', 10);
            $cols = $action === 'reset_grid' ? 12 : (int) $request->input('so_cot', 12);
            $res = $this->roomRepo->resizeRoomGrid($maPhong, $rows, $cols);

            return redirect()->route('admin.rooms', $routeBase)
                ->with($res['ok'] ? 'toast_success' : 'toast_warning', $res['message']);
        }

        if ($action === 'add_room') {
            $code = $this->adminService->nextRoomCode();
            $roomNum = (int) preg_replace('/\D/', '', $code) ?: (PhongChieu::count() + 1);
            $targetRap = (string) $request->input('ma_rap', $cinemaFilter !== 'ALL' ? $cinemaFilter : 'RAP01');
            if (! RapChieu::where('ma_rap', $targetRap)->exists()) {
                $targetRap = RapChieu::orderBy('ma_rap')->value('ma_rap') ?? 'RAP01';
            }
            $rows = max(4, min(10, (int) $request->input('so_hang', 10)));
            $cols = max(4, min(14, (int) $request->input('so_cot', 12)));
            $created = $this->roomRepo->createRoom([
                'ma_phong' => $code,
                'ma_rap' => $targetRap,
                'ten_phong' => trim((string) $request->input('ten_phong', '')) ?: ('Phòng '.$roomNum),
                'dinh_dang_phong' => $request->input('dinh_dang_phong', '2D'),
                'so_hang' => $rows,
                'so_cot' => $cols,
                'so_ghe' => $rows * $cols,
                'trang_thai' => $request->input('trang_thai', 'Hoạt động'),
            ]);

            return redirect()->route('admin.rooms', array_filter(['room' => $created->ma_phong, 'cinema' => $created->ma_rap]))
                ->with('toast_success', "Đã tạo phòng chiếu mới {$created->ma_phong} ({$rows}×{$cols})");
        }

        if ($action === 'delete_room') {
            $hasSoldTickets = \App\Models\Ve::whereHas('ghe', fn ($q) => $q->where('ma_phong', $maPhong))
                ->whereIn('trang_thai', ['Đã bán', 'Đã sử dụng', 'Đang giữ'])
                ->exists();
            if ($hasSoldTickets) {
                return back()->with('toast_error', "Không thể xóa phòng {$maPhong} vì đang có vé đã bán hoặc đang giữ.");
            }
            $result = $this->adminService->deleteRoom($maPhong);
            $params = $result['ok']
                ? array_filter(['cinema' => $cinemaFilter !== 'ALL' ? $cinemaFilter : null])
                : $routeBase;

            return redirect()->route('admin.rooms', $params)
                ->with($result['ok'] ? 'toast_success' : 'toast_warning', $result['message']);
        }

        $existingRoom = PhongChieu::find($maPhong);
        $room = $this->roomRepo->updateRoom($maPhong, [
            'ma_rap' => $request->input('ma_rap', $existingRoom?->ma_rap ?? 'RAP01'),
            'ten_phong' => $request->input('ten_phong', 'Phòng '.$maPhong),
            'dinh_dang_phong' => $request->input('dinh_dang_phong', 'IMAX'),
            'trang_thai' => $request->input('trang_thai', 'Hoạt động'),
        ]);

        return redirect()->route('admin.rooms', array_filter(['room' => $room->ma_phong, 'cinema' => $cinemaFilter !== 'ALL' ? $cinemaFilter : null]))
            ->with('toast_success', "Đã lưu thông tin {$room->ten_phong}");
    }

    public function pricing(Request $request): View
    {
        $dayFilter = (string) ($request->input('day_type') ?? $request->input('day', 'ALL'));
        $formatFilter = (string) $request->input('format', 'ALL');
        $seatTypeFilter = (string) ($request->input('seat_type') ?? $request->input('seat', 'ALL'));

        $rules = $this->pricingRepo->filterPricingRules($dayFilter, $formatFilter, $seatTypeFilter);
        $combos = $this->pricingRepo->allCombos();
        $vouchers = $this->pricingRepo->filterVouchers();

        return view('admin.pricing', [
            'pricingRules' => $rules,
            'activeRule' => $rules->firstWhere('ma_bang_gia', $request->input('rule')) ?? $rules->first(),
            'dayFilter' => $dayFilter,
            'formatFilter' => $formatFilter,
            'seatTypeFilter' => $seatTypeFilter,
            'seatFilter' => $seatTypeFilter,
            'combos' => $combos,
            'activeCombo' => $combos->firstWhere('ma_combo', $request->input('combo', 'CB01')) ?? $combos->first(),
            'vouchers' => $vouchers,
            'activeVoucher' => $vouchers->firstWhere('ma_voucher', $request->input('voucher', 'CGV-GOLD-50K')) ?? $vouchers->first(),
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }

    public function submitPricing(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action');

        if ($action === 'delete_rule') {
            if (\App\Models\BangGia::count() <= 1) {
                return back()->with('toast_error', 'Cần giữ lại ít nhất 1 quy tắc bảng giá.');
            }
            $code = (string) $request->input('ma_bang_gia');
            if ($code !== '') {
                $this->pricingRepo->deletePricingRule($code);

                return redirect()->route('admin.pricing')
                    ->with('toast_warning', "Đã xóa mức giá {$code}");
            }

            return back()->with('toast_warning', 'Không tìm thấy mã bảng giá để xóa.');
        }

        if ($action === 'save_rule' || $action === 'add_rule') {
            if ($action === 'add_rule') {
                $nextBg = \App\Models\BangGia::count() + 1;
                $code = 'BG'.str_pad((string) $nextBg, 2, '0', STR_PAD_LEFT);
                while (\App\Models\BangGia::find($code)) {
                    $nextBg++;
                    $code = 'BG'.str_pad((string) $nextBg, 2, '0', STR_PAD_LEFT);
                }
            } else {
                $code = (string) $request->input('ma_bang_gia', 'BG03');
            }

            $loaiGhe = (string) $request->input('loai_ghe', 'VIP');
            $dinhDang = (string) $request->input('dinh_dang', 'IMAX');
            $loaiNgay = (string) $request->input('loai_ngay', 'Cuối tuần');
            $khungGio = (string) $request->input('khung_gio', 'Sau 17:00');
            $price = (int) preg_replace('/\D/', '', (string) $request->input('gia_co_ban', '135000')) ?: 135000;
            $fromDate = $this->showtimeRepo->normalizeDateYmd($request->input('hieu_luc_tu'));
            $toDate = $this->showtimeRepo->normalizeDateYmd($request->input('hieu_luc_den'));

            $dup = $this->pricingRepo->findDuplicatePricingRule($loaiGhe, $dinhDang, $loaiNgay, $khungGio, $code);
            if (
                $dup
                && ($dup->hieu_luc_tu?->format('Y-m-d') ?? null) === $fromDate
                && ($dup->hieu_luc_den?->format('Y-m-d') ?? null) === $toDate
            ) {
                return redirect()->route('admin.pricing', ['rule' => $dup->ma_bang_gia])
                    ->with('toast_error', "Đã tồn tại mức giá {$dup->ma_bang_gia} cho {$loaiGhe} · {$dinhDang} · {$loaiNgay} · {$khungGio}.");
            }

            $this->pricingRepo->upsertPricingRule([
                'ma_bang_gia' => $code,
                'loai_ghe' => $loaiGhe,
                'dinh_dang' => $dinhDang,
                'loai_ngay' => $loaiNgay,
                'khung_gio' => $khungGio,
                'gia_co_ban' => $price,
                'hieu_luc_tu' => $fromDate,
                'hieu_luc_den' => $toDate,
                'trang_thai' => $request->input('trang_thai_gia', 'Đang áp dụng'),
            ]);

            return redirect()->route('admin.pricing', ['rule' => $code])
                ->with('toast_success', ($action === 'add_rule' ? 'Đã thêm mức giá ' : 'Đã lưu giá vé ').$code.' ('.\App\Support\CgvFormat::vnd($price).' · chỉ áp dụng cho đơn mới)');
        }

        if ($action === 'delete_combo') {
            $code = (string) $request->input('ma_combo');
            $res = $this->pricingRepo->deleteCombo($code);

            return redirect()->route('admin.pricing')
                ->with($res['ok'] ? 'toast_warning' : 'toast_error', $res['message']);
        }

        if ($action === 'save_combo' || $action === 'add_combo') {
            if ($action === 'add_combo') {
                $nextNum = Combo::count() + 1;
                do {
                    $code = 'CB'.str_pad((string) $nextNum, 2, '0', STR_PAD_LEFT);
                    $nextNum++;
                } while (Combo::where('ma_combo', $code)->exists());

                $this->pricingRepo->upsertCombo([
                    'ma_combo' => $code,
                    'ten_combo' => 'Combo mới '.$code,
                    'mo_ta' => '1 Bắp lớn + 1 Nước ngọt',
                    'don_gia' => 89000,
                    'hinh_anh' => '/images/combo-my.jpg',
                    'trang_thai' => 'Đang bán',
                ]);

                return redirect()->route('admin.pricing', ['combo' => $code])
                    ->with('toast_success', 'Đã thêm combo mới '.$code);
            }

            $code = (string) $request->input('ma_combo', 'CB01');
            $existing = Combo::find($code);
            $price = (int) preg_replace('/\D/', '', (string) $request->input('don_gia', '89000')) ?: 89000;
            $imagePath = $this->storeUploadedImage($request->file('combo_image_file'), strtolower($code))
                ?? (trim((string) $request->input('hinh_anh', '')) ?: ($existing?->hinh_anh ?? '/images/combo-my.jpg'));

            $this->pricingRepo->upsertCombo([
                'ma_combo' => $code,
                'ten_combo' => $request->input('ten_combo', 'My Combo'),
                'mo_ta' => $request->input('mo_ta', ''),
                'don_gia' => $price,
                'hinh_anh' => $imagePath,
                'trang_thai' => $request->input('trang_thai', 'Đang bán'),
            ]);

            return redirect()->route('admin.pricing', ['combo' => $code])
                ->with('toast_success', 'Đã lưu combo '.$request->input('ten_combo'));
        }

        if ($action === 'delete_voucher') {
            $code = (string) $request->input('ma_voucher');
            $res = $this->pricingRepo->deleteVoucher($code);

            return redirect()->route('admin.pricing')
                ->with($res['ok'] ? 'toast_warning' : 'toast_error', $res['message']);
        }

        if ($action === 'save_voucher' || $action === 'add_voucher') {
            if ($action === 'add_voucher') {
                do {
                    $code = 'CGV-NEW-'.random_int(10, 99);
                } while (Voucher::where('ma_voucher', $code)->exists());
            } else {
                $code = strtoupper(trim((string) $request->input('ma_voucher', 'CGV-GOLD-50K')));
            }
            $existing = Voucher::find($code);
            $disp = (string) $request->input('hien_thi_giam', '50.000 đ');
            $isPct = str_contains($disp, '%') || $request->input('loai_giam') === 'percent';
            $val = (int) preg_replace('/\D/', '', $disp) ?: 50000;
            $expiry = CgvFormat::parseDate(
                (string) $request->input('han_su_dung', ''),
                $existing?->han_su_dung?->format('Y-m-d') ?? '2026-12-31'
            );

            $rules = $existing?->quy_tac ?? ['Áp dụng cho hóa đơn vé CGV.'];
            if ($request->has('quy_tac_text')) {
                $lines = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $request->input('quy_tac_text')) ?: [])));
                if (! empty($lines)) {
                    $rules = $lines;
                }
            }

            $minOrder = $request->has('don_toi_thieu')
                ? max(0, (int) preg_replace('/\D/', '', (string) $request->input('don_toi_thieu')))
                : ($existing?->don_toi_thieu ?? 150000);
            $remaining = $request->has('so_luot_con_lai')
                ? max(0, (int) $request->input('so_luot_con_lai'))
                : ($existing?->so_luot_con_lai ?? 5);

            $reqTier = strtoupper(trim((string) $request->input('hang_yeu_cau', $existing?->hang_yeu_cau ?? Voucher::TIER_ALL)));
            if (! in_array($reqTier, [Voucher::TIER_ALL, Voucher::TIER_GOLD, Voucher::TIER_VIP, Voucher::TIER_U22], true)) {
                $reqTier = Voucher::TIER_ALL;
            }

            $this->pricingRepo->upsertVoucher([
                'ma_voucher' => $code,
                'tieu_de' => trim((string) $request->input('tieu_de', '')) ?: ($existing?->tieu_de ?? $code),
                'badge' => trim((string) $request->input('badge', '')) ?: ($existing?->badge ?? $code),
                'hang_yeu_cau' => $reqTier,
                'hien_thi_giam' => $disp,
                'loai_giam' => $isPct ? 'percent' : 'fixed',
                'gia_tri_giam' => $val,
                'don_toi_thieu' => $minOrder,
                'han_su_dung' => $expiry,
                'so_luot_con_lai' => $remaining,
                'quy_tac' => $rules,
                'trang_thai' => $request->input('trang_thai', 'Còn hiệu lực'),
                'da_luu' => $existing?->da_luu ?? false,
            ]);

            return redirect()->route('admin.pricing', ['voucher' => $code])
                ->with('toast_success', ($action === 'add_voucher' ? 'Đã tạo voucher mới ' : 'Đã lưu voucher ').$code);
        }

        return back();
    }

    public function people(Request $request): View
    {
        $members = $this->customerRepo->filterMembers($request->input('mq'), $request->input('tier'));
        $staff = $this->customerRepo->filterStaff($request->input('sq'), $request->input('role'));

        $activeMember = $members->firstWhere('ma_kh', $request->input('member')) ?? $members->first();
        $activeStaff = $staff->firstWhere('ma_nv', $request->input('staff')) ?? $staff->first();

        $thresholds = $this->adminService->pointTierThresholds();

        return view('admin.people', [
            'members' => $members,
            'activeMember' => $activeMember,
            'staff' => $staff,
            'activeStaff' => $activeStaff,
            'cinemas' => $this->roomRepo->allCinemas(),
            'memberSearch' => $request->input('mq', ''),
            'tierFilter' => $request->input('tier', 'ALL'),
            'staffSearch' => $request->input('sq', ''),
            'roleFilter' => $request->input('role', 'ALL'),
            'goldPointMin' => $thresholds['goldPoints'],
            'vipPointMin' => $thresholds['vipPoints'],
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }

    public function submitPeople(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action');

        if ($action === 'add_member') {
            $code = $this->adminService->nextMemberCode();
            $suffix = str_pad((string) preg_replace('/\D/', '', $code), 4, '0', STR_PAD_LEFT);
            $phone = '09'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            while (KhachHang::where('so_dien_thoai', $phone)->exists()) {
                $phone = '09'.str_pad((string) random_int(10000000, 99999999), 8, '0', STR_PAD_LEFT);
            }
            $kh = $this->customerRepo->createMemberWithCard([
                'ma_kh' => $code,
                'ho_ten' => 'Hội viên mới '.$code,
                'so_dien_thoai' => $phone,
                'email' => strtolower($code).'@cgv.vn',
                'ngay_sinh' => '2000-01-01',
                'mat_khau_bam' => Hash::make('cgv2026demo'),
            ], [
                'ma_the' => 'CGV-HV-'.$suffix.random_int(10, 99),
                'hang_the' => 'Member',
                'diem_tich_luy' => 0,
                'tong_chi_tieu_nam' => 0,
                'nguong_vip' => ThamSo::intValue('NGUONG_VIP', 10000000),
                'trang_thai' => 'Hoạt động',
            ]);

            return redirect()->route('admin.people', ['member' => $kh->ma_kh])
                ->with('toast_success', "Đã tạo hội viên mới {$kh->ma_kh}");
        }

        if ($action === 'recalculate_tier') {
            $maKh = (string) $request->input('ma_kh', 'KH01');
            $overridePoints = $request->has('diem_tich_luy')
                ? max(0, (int) preg_replace('/\D/', '', (string) $request->input('diem_tich_luy')))
                : null;
            $res = $this->adminService->recalculateMemberTier($maKh, $overridePoints);

            return redirect()->route('admin.people', ['member' => $maKh])
                ->with($res['ok'] ? 'toast_success' : 'toast_warning', $res['message']);
        }

        if ($action === 'save_member' || $action === 'toggle_lock_member') {
            $maKh = (string) $request->input('ma_kh', 'KH01');
            $kh = $this->customerRepo->findCustomerWithCard($maKh);

            if ($action === 'toggle_lock_member') {
                $next = $kh->theHoiVien?->trang_thai === 'Đã khóa' ? 'Hoạt động' : 'Đã khóa';
                $this->customerRepo->updateCustomerAndCard($maKh, [], ['trang_thai' => $next]);

                return redirect()->route('admin.people', ['member' => $maKh])
                    ->with('toast_warning', $next === 'Đã khóa' ? "Đã khóa tạm thẻ {$kh->theHoiVien?->ma_the}" : "Đã mở khóa thẻ {$kh->theHoiVien?->ma_the}");
            }

            $phoneRaw = trim((string) $request->input('so_dien_thoai', ''));
            $email = mb_strtolower(trim((string) $request->input('email', '')));
            $conflict = $this->customerRepo->findConflictForMember($phoneRaw, $email, $maKh);
            if ($conflict) {
                return redirect()->route('admin.people', ['member' => $maKh])
                    ->with('toast_error', "Số điện thoại hoặc email đã thuộc về hội viên {$conflict->ho_ten} ({$conflict->ma_kh}).");
            }

            $dob = CgvFormat::parseDate(
                (string) $request->input('ngay_sinh', ''),
                $kh?->ngay_sinh?->format('Y-m-d') ?? '1995-01-01'
            );

            $oldPoints = (int) ($kh?->theHoiVien?->diem_tich_luy ?? 0);
            $oldTier = (string) ($kh?->theHoiVien?->hang_the ?? 'Member');
            $newPoints = max(0, (int) preg_replace('/\D/', '', (string) $request->input('diem_tich_luy', (string) $oldPoints)));
            $requestedTier = (string) $request->input('hang_the', $oldTier);
            $resolvedTier = ($newPoints !== $oldPoints && $requestedTier === $oldTier)
                ? $this->adminService->resolveTierByPoints($newPoints)
                : $requestedTier;

            $this->customerRepo->updateCustomerAndCard($maKh, [
                'ho_ten' => $request->input('ho_ten'),
                'so_dien_thoai' => $phoneRaw !== '' ? $phoneRaw : null,
                'email' => $email,
                'ngay_sinh' => $dob,
            ], [
                'hang_the' => $resolvedTier,
                'diem_tich_luy' => $newPoints,
            ]);

            return redirect()->route('admin.people', ['member' => $maKh])
                ->with('toast_success', 'Đã lưu hồ sơ hội viên '.$request->input('ho_ten')." ({$resolvedTier})");
        }

        if ($action === 'delete_staff') {
            $maNv = (string) $request->input('ma_nv');
            $res = $this->customerRepo->deleteStaff($maNv);

            return redirect()->route('admin.people')
                ->with($res['ok'] ? 'toast_warning' : 'toast_error', $res['message']);
        }

        if ($action === 'add_staff') {
            $nextNum = NhanVien::count() + 1;
            do {
                $nextCode = 'NV'.str_pad((string) $nextNum, 2, '0', STR_PAD_LEFT);
                $nextNum++;
            } while (NhanVien::where('ma_nv', $nextCode)->exists());

            $emailNum = (int) preg_replace('/\D/', '', $nextCode);
            do {
                $defaultEmail = 'nv'.str_pad((string) $emailNum, 2, '0', STR_PAD_LEFT).'@cgv.vn';
                $emailNum++;
            } while ($this->customerRepo->findConflictForStaffEmail($defaultEmail) !== null);

            $nv = $this->customerRepo->upsertStaffWithPermissions([
                'ma_nv' => $nextCode,
                'ma_rap' => ThamSo::strValue('ACTIVE_CINEMA_ID', 'RAP01'),
                'ho_ten' => 'Nhân viên '.$nextCode,
                'chuc_vu' => 'Nhân viên bán vé',
                'ca_lam_viec' => 'Ca sáng',
                'ten_dang_nhap' => $nextCode,
                'email' => $defaultEmail,
                'mat_khau_bam' => bcrypt('cgv2026demo'),
                'trang_thai' => 'Hoạt động',
            ], ['BAN_VE_HOAN_VE', 'TRA_CUU_HOI_VIEN']);

            return redirect()->route('admin.people', ['staff' => $nv->ma_nv])
                ->with('toast_success', "Đã thêm nhân viên mới {$nextCode}");
        }

        $maNv = (string) $request->input('ma_nv', 'NV01');
        $existingStaff = NhanVien::find($maNv);
        $perms = [];
        if ($request->boolean('perm_pos')) {
            $perms[] = 'BAN_VE_HOAN_VE';
        }
        if ($request->boolean('perm_member')) {
            $perms[] = 'TRA_CUU_HOI_VIEN';
        }
        if ($request->boolean('perm_checkin')) {
            $perms[] = 'SOAT_VE';
        }
        if ($request->boolean('perm_reconcile')) {
            $perms[] = 'LICH_CHIEU_DOI_SOAT';
        }
        if ($request->boolean('perm_admin')) {
            $perms[] = 'QUAN_LY_RAP';
        }

        $shiftRaw = (string) $request->input('ca_lam_viec', $existingStaff?->ca_lam_viec ?? 'Ca sáng');
        $shiftClean = str_contains($shiftRaw, 'tối')
            ? 'Ca tối'
            : (str_contains($shiftRaw, 'sáng') ? 'Ca sáng' : (str_contains($shiftRaw, 'Hành') ? 'Hành chính' : $shiftRaw));

        $staffPayload = [
            'ma_nv' => $maNv,
            'ma_rap' => $request->input('ma_rap', $existingStaff?->ma_rap ?? 'RAP01'),
            'chuc_vu' => str_replace(' (Box Office)', '', (string) $request->input('chuc_vu', 'Nhân viên bán vé')),
            'ca_lam_viec' => $shiftClean,
            'trang_thai' => $request->input('trang_thai', $existingStaff?->trang_thai ?? 'Hoạt động'),
        ];
        if ($request->filled('ho_ten')) {
            $staffPayload['ho_ten'] = trim((string) $request->input('ho_ten'));
        }
        if ($request->has('email')) {
            $emailRaw = mb_strtolower(trim((string) $request->input('email', '')));
            if ($emailRaw !== '') {
                if (mb_strlen($emailRaw) > 100 || ! filter_var($emailRaw, FILTER_VALIDATE_EMAIL)) {
                    return redirect()->route('admin.people', ['staff' => $maNv])
                        ->withInput($request->only(['action', 'ma_nv', 'ho_ten', 'email']))
                        ->with('toast_error', 'Email nhân sự không hợp lệ.');
                }
                $conflict = $this->customerRepo->findConflictForStaffEmail($emailRaw, $maNv);
                if ($conflict) {
                    return redirect()->route('admin.people', ['staff' => $maNv])
                        ->withInput($request->only(['action', 'ma_nv', 'ho_ten', 'email']))
                        ->with('toast_error', "Email {$emailRaw} đã thuộc về nhân viên {$conflict->ho_ten} ({$conflict->ma_nv}).");
                }
                $staffPayload['email'] = $emailRaw;
            } else {
                $staffPayload['email'] = null;
            }
        }
        if ($request->filled('new_password')) {
            $staffPayload['mat_khau_bam'] = Hash::make((string) $request->input('new_password'));
        }
        $nv = $this->customerRepo->upsertStaffWithPermissions($staffPayload, $perms);

        return redirect()->route('admin.people', ['staff' => $nv->ma_nv])
            ->with('toast_success', "Đã cập nhật thông tin & quyền cho {$nv->ho_ten}");
    }

    public function reports(Request $request): View
    {
        $reconciliations = $this->pricingRepo->allReconciliations();
        $selectedRecon = $reconciliations->firstWhere('ma_bb', $request->input('bb')) ?? $reconciliations->first();

        $filters = [
            'cinema' => $request->input('cinema', 'ALL'),
            'shift' => $request->input('shift', 'Tất cả các ca'),
            'channel' => $request->input('channel', 'ALL'),
            'date_from' => $request->input('date_from', $request->input('date', '')),
            'date_to' => $request->input('date_to', $request->input('date', '')),
            'pending_q' => $request->input('pending_q', ''),
        ];
        $analytics = $this->adminService->buildReportAnalytics($filters);

        $orderQuery = trim((string) $request->input('oq', ''));
        $orderStatus = (string) $request->input('ostatus', 'ALL');

        $filteredTransactions = $analytics['transactions']
            ->filter(function ($don) use ($orderQuery, $orderStatus): bool {
                if ($orderStatus !== '' && strtoupper($orderStatus) !== 'ALL') {
                    $matchedStatus = match ($orderStatus) {
                        'Hoàn tiền', 'Đã hoàn vé' => $don->isFullyRefunded() || $don->isPartiallyRefunded(),
                        'Hoàn tiền một phần' => $don->isPartiallyRefunded(),
                        'Cần hoàn tiền' => $don->needsRefund(),
                        default => $don->display_status === $orderStatus || $don->trang_thai === $orderStatus,
                    };
                    if (! $matchedStatus) {
                        return false;
                    }
                }
                if ($orderQuery !== '') {
                    $needle = mb_strtolower($orderQuery);
                    $hay = mb_strtolower(
                        $don->ma_don.' '
                        .($don->ma_ve_hien_thi ?? '').' '
                        .($don->ten_nguoi_giu ?? '').' '
                        .($don->ghe_tom_tat ?? '').' '
                        .($don->ghe_da_hoan ?? '').' '
                        .($don->suatChieu?->phim?->ten_phim ?? '')
                    );
                    if (! str_contains($hay, $needle)) {
                        return false;
                    }
                }

                return true;
            })
            ->values();

        return view('admin.reports', [
            'cinemas' => $this->roomRepo->allCinemas(),
            'reconciliations' => $reconciliations,
            'selectedRecon' => $selectedRecon,
            'kpis' => $analytics['kpis'],
            'transactions' => $filteredTransactions,
            'pendingOrders' => $analytics['pendingOrders'],
            'chartBars' => $analytics['chartBars'],
            'roomOccupancy' => $analytics['roomOccupancy'],
            'analytics' => $analytics,
            'orderQuery' => $orderQuery,
            'orderStatus' => $orderStatus,
            'dateFrom' => (string) $filters['date_from'],
            'dateTo' => (string) $filters['date_to'],
            'shiftFilter' => (string) $filters['shift'],
            'cinemaFilter' => (string) $filters['cinema'],
            'channelFilter' => (string) $filters['channel'],
            'pendingQuery' => (string) $filters['pending_q'],
            'staffName' => session('auth_staff_name', 'Nguyễn Lan'),
            'staffSub' => session('auth_staff_sub', 'Kế toán'),
        ]);
    }

    public function approveReport(Request $request): RedirectResponse
    {
        $maBb = (string) $request->input('ma_bb', 'BB-3011-C2');
        $note = $request->input('recon_note');
        $this->opsService->approveReconciliation($maBb, session('auth_staff_id', 'QL01'), $note);

        return redirect()->route('admin.reports', ['bb' => $maBb])
            ->with('toast_success', "Đã phê duyệt kết quả đối soát {$maBb}");
    }

    public function refundOrder(Request $request): RedirectResponse
    {
        $code = (string) $request->input('ticket_code', '');
        $perms = session('auth_permissions', []);
        $rawVeIds = $request->input('ve_ids');
        $veIds = is_array($rawVeIds) ? $rawVeIds : (is_string($rawVeIds) && trim($rawVeIds) !== '' ? explode(',', $rawVeIds) : null);

        $res = $this->opsService->refundTicket(
            $code,
            (string) $request->input('reason', 'Quản lý hoàn từ báo cáo Admin'),
            (string) $request->input('refund_method', 'Hoàn tiền về phương thức gốc'),
            is_array($perms) ? $perms : [],
            [
                've_ids' => $veIds,
                'refund_scope' => (string) $request->input('refund_scope', ''),
                'staff_id' => session('auth_staff_id', 'QL01'),
            ]
        );

        return redirect()->route('admin.reports')
            ->with($res['ok'] ? 'toast_success' : 'toast_warning', $res['message']);
    }

    public function exportCsv(Request $request): Response
    {
        $filters = [
            'cinema' => $request->input('cinema', 'ALL'),
            'shift' => $request->input('shift', 'Tất cả các ca'),
            'channel' => $request->input('channel', 'ALL'),
            'date_from' => $request->input('date_from', $request->input('date', '')),
            'date_to' => $request->input('date_to', $request->input('date', '')),
        ];
        $analytics = $this->adminService->buildReportAnalytics($filters);
        $kpis = $analytics['kpis'];

        $csvEscape = static fn (mixed $val): string => '"'.str_replace('"', '""', (string) $val).'"';

        $lines = [
            'Loai,Ma don,Thoi gian,Kenh ban,Rap,Phim,Phuong thuc,Tien ve (VND),Tien combo (VND),Giam gia (VND),Thuc thu (VND),Da hoan (VND),Can hoan (VND),Ghe da hoan,Trang thai',
        ];
        foreach ($analytics['transactions'] as $tx) {
            $rapName = $tx->suatChieu?->phongChieu?->rapChieu?->ten_rap ?? $tx->nhanVien?->rapChieu?->ten_rap ?? 'CGV Hùng Vương Plaza';
            $phimName = $tx->suatChieu?->phim?->ten_phim ?? 'Bắp nước F&B';
            $rowType = match (true) {
                $tx->needsRefund() => 'CAN_HOAN_TIEN',
                $tx->isFullyRefunded() => 'HOAN_VE',
                $tx->isPartiallyRefunded() => 'HOAN_MOT_PHAN',
                default => 'BAN_HANG',
            };
            $lines[] = implode(',', [
                $csvEscape($rowType),
                $csvEscape($tx->ma_don),
                $csvEscape(($tx->thoi_gian_tao ?? $tx->created_at)?->timezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') ?? ''),
                $csvEscape($tx->kenh_ban),
                $csvEscape($rapName),
                $csvEscape($phimName),
                $csvEscape($tx->phuong_thuc ?? ''),
                (int) $tx->tong_tien_ve,
                (int) $tx->tong_tien_combo,
                (int) $tx->tien_giam_gia,
                (int) $tx->tong_thanh_toan,
                (int) $tx->so_tien_da_hoan,
                (int) $tx->so_tien_can_hoan,
                $csvEscape($tx->ghe_da_hoan ?? ''),
                $csvEscape($tx->trang_thai),
            ]);
        }
        $lines[] = implode(',', [
            $csvEscape('TONG_HOP'),
            $csvEscape('ALL'),
            $csvEscape(($filters['date_from'] ?: 'Tất cả').' -> '.($filters['date_to'] ?: 'Hôm nay')),
            $csvEscape($filters['channel']),
            $csvEscape($filters['cinema']),
            $csvEscape('Ve='.$kpis['ticketsSold'].' | Online='.$kpis['onlineRevenue'].' | Quay='.$kpis['posRevenue']),
            $csvEscape($filters['shift']),
            (int) $kpis['ticketRevenue'],
            (int) $kpis['comboRevenue'],
            (int) $kpis['discountTotal'],
            (int) $kpis['grossRevenue'],
            (int) $kpis['refundTotal'],
            (int) ($kpis['pendingRefundTotal'] ?? 0),
            $csvEscape('ChoHoan='.($kpis['pendingRefundCount'] ?? 0)),
            $csvEscape('Thuần='.$kpis['netRevenue']),
        ]);

        return response("\xEF\xBB\xBF".implode("\n", $lines), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="bao-cao-cgv-doi-soat.csv"',
        ]);
    }

    public function settings(): View
    {
        return view('admin.settings', [
            'params' => ThamSo::allAsMap(),
            'paramRows' => $this->pricingRepo->allParameters(),
            'cinemas' => $this->roomRepo->allCinemas(),
            'movies' => $this->phimRepo->allOrdered(),
            'payosStatus' => $this->payosService->configStatus(),
            'payoutStatus' => $this->payosService->payoutConfigStatus(),
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }

    public function submitSettings(Request $request): RedirectResponse
    {
        $action = (string) $request->input('action', 'save_settings');
        if (in_array($action, ['save_cinema', 'add_cinema', 'delete_cinema'], true)) {
            return $this->handleCinemaAction($request, 'admin.settings');
        }

        $schema = [
            'BRAND_SUBTITLE' => ['label' => 'Nhãn phụ thương hiệu trên header', 'type' => 'str', 'default' => 'CINEMAS'],
            'ACTIVE_CINEMA_ID' => ['label' => 'Cụm rạp mặc định đang vận hành', 'type' => 'str', 'default' => 'RAP01'],
            'HERO_PINNED_MOVIE' => ['label' => 'Phim ghim đứng đầu Hero trang chủ', 'type' => 'str', 'default' => 'AUTO'],
            'HERO_MAX_SLIDES' => ['label' => 'Số slide banner tối đa trang chủ', 'type' => 'int', 'default' => '3'],
            'EXPLORE_HEADLINE' => ['label' => 'Tiêu đề mục khám phá trang chủ', 'type' => 'str', 'default' => 'Tối nay, xem gì?'],
            'EXPLORE_SUBTITLE' => ['label' => 'Mô tả phụ mục khám phá trang chủ', 'type' => 'str', 'default' => 'Chọn phim. Chọn ghế. Tận hưởng.'],
            'FOOTER_TAGLINE' => ['label' => 'Khẩu hiệu chân trang (Footer)', 'type' => 'str', 'default' => 'Điện ảnh kết nối mọi cảm xúc.'],
            'HOTLINE' => ['label' => 'Tổng đài hỗ trợ khách hàng', 'type' => 'str', 'default' => '1900 6017'],
            'SUPPORT_HOURS' => ['label' => 'Khung giờ hỗ trợ tổng đài', 'type' => 'str', 'default' => '08:00 – 22:00'],
            'PROMO_BANNER_EYEBROW' => ['label' => 'Dòng dẫn banner trang Ưu đãi', 'type' => 'str', 'default' => 'THÊM ƯU ĐÃI. THÊM TRẢI NGHIỆM.'],
            'PROMO_BANNER_TITLE' => ['label' => 'Tiêu đề banner trang Ưu đãi', 'type' => 'str', 'default' => 'Một tấm vé. Nhiều đặc quyền.'],
            'PROMO_BANNER_STAT' => ['label' => 'Số nổi bật banner trang Ưu đãi', 'type' => 'str', 'default' => '50K'],
            'PROMO_BANNER_SUBTITLE' => ['label' => 'Nhãn phụ số nổi bật trang Ưu đãi', 'type' => 'str', 'default' => 'DÀNH CHO HỘI VIÊN GOLD'],
            'THOI_GIAN_GIU_GHE' => ['label' => 'Thời gian giữ ghế tạm (phút)', 'type' => 'int', 'default' => '10'],
            'SO_GHE_TOI_DA' => ['label' => 'Số ghế tối đa mỗi đơn', 'type' => 'int', 'default' => '8'],
            'KHOANG_DON_PHONG' => ['label' => 'Khoảng nghỉ dọn phòng (phút)', 'type' => 'int', 'default' => '15'],
            'SO_PHUT_QUANG_CAO' => ['label' => 'Thời lượng quảng cáo đầu giờ (phút)', 'type' => 'int', 'default' => '10'],
            'GIO_HOAN_TOI_THIEU' => ['label' => 'Thời gian hoàn vé tối thiểu trước giờ chiếu (giờ)', 'type' => 'int', 'default' => '2'],
            'NGUONG_DUYET_HOAN' => ['label' => 'Ngưỡng tiền hoàn cần quản lý duyệt (VNĐ)', 'type' => 'int', 'default' => '500000'],
            'NGUONG_GOLD' => ['label' => 'Ngưỡng chi tiêu hạng Gold Member (VNĐ/năm)', 'type' => 'int', 'default' => '4000000'],
            'NGUONG_VIP' => ['label' => 'Ngưỡng chi tiêu hạng VIP (VNĐ/năm)', 'type' => 'int', 'default' => '10000000'],
            'LOYALTY_VND_PER_POINT' => ['label' => 'Tỷ lệ tích điểm (VNĐ = 1 điểm)', 'type' => 'int', 'default' => '10000'],
            'REDEEM_POINTS_COST' => ['label' => 'Số điểm chuẩn để đổi ưu đãi', 'type' => 'int', 'default' => '500'],
            'REDEEM_DISCOUNT_AMOUNT' => ['label' => 'Giá trị giảm tương ứng (VNĐ)', 'type' => 'int', 'default' => '50000'],
            'ONLINE_BOOKING_ENABLED' => ['label' => 'Cho phép đặt vé trực tuyến', 'type' => 'bool', 'default' => '1'],
            'PAY_PAYOS_ENABLED' => ['label' => 'Bật cổng thanh toán VietQR (payOS)', 'type' => 'bool', 'default' => '1'],
            'PAY_WALLET_ENABLED' => ['label' => 'Bật ví điện tử MoMo / ZaloPay', 'type' => 'bool', 'default' => '1'],
            'PAY_CARD_ENABLED' => ['label' => 'Bật thẻ ATM / Visa / Mastercard', 'type' => 'bool', 'default' => '1'],
        ];

        $isReset = $action === 'reset_settings';
        foreach ($schema as $key => $meta) {
            if ($isReset) {
                $val = $meta['default'];
            } elseif ($meta['type'] === 'bool') {
                $val = $request->boolean('settings.'.$key) ? '1' : '0';
            } elseif ($meta['type'] === 'int') {
                $raw = $request->input('settings.'.$key, ThamSo::strValue($key, $meta['default']));
                $num = (int) preg_replace('/\D/', '', (string) $raw);
                $val = (string) ($num > 0 ? $num : (int) $meta['default']);
            } else {
                $raw = trim((string) $request->input('settings.'.$key, ThamSo::strValue($key, $meta['default'])));
                $val = $raw !== '' ? $raw : $meta['default'];
            }
            ThamSo::setValue($key, $val, $meta['label']);
        }

        if ($activeCinema = RapChieu::find(ThamSo::strValue('ACTIVE_CINEMA_ID', 'RAP01'))) {
            session([
                'selected_cinema' => $activeCinema->ten_rap,
                'selected_city' => $activeCinema->thanh_pho,
            ]);
        }

        return redirect()->route('admin.settings')
            ->with($isReset ? 'toast_info' : 'toast_success', $isReset ? 'Đã khôi phục toàn bộ cấu hình web về mặc định.' : 'Đã lưu toàn bộ cấu hình web & quy định nghiệp vụ.');
    }

    private function handleCinemaAction(Request $request, string $redirectRoute): RedirectResponse
    {
        $action = (string) $request->input('action');
        if ($action === 'add_cinema') {
            $code = $this->adminService->nextCinemaCode();
            $created = $this->roomRepo->upsertCinema([
                'ma_rap' => $code,
                'ten_rap' => trim((string) $request->input('ten_rap', '')) ?: ('CGV Cụm rạp '.$code),
                'thanh_pho' => trim((string) $request->input('thanh_pho', '')) ?: 'TP. Hồ Chí Minh',
                'dia_chi' => trim((string) $request->input('dia_chi', '')) ?: 'Đang cập nhật địa chỉ',
                'so_dien_thoai' => trim((string) $request->input('so_dien_thoai', '')) ?: ThamSo::strValue('HOTLINE', '19006017'),
                'phu_thu_rap' => (int) $request->input('phu_thu_rap', 0),
            ]);

            return redirect()->route($redirectRoute)
                ->with('toast_success', "Đã thêm cụm rạp {$created->ten_rap} ({$created->ma_rap}).");
        }

        if ($action === 'delete_cinema') {
            $res = $this->roomRepo->deleteCinema((string) $request->input('ma_rap'));

            return redirect()->route($redirectRoute)
                ->with($res['ok'] ? 'toast_warning' : 'toast_error', $res['message']);
        }

        $maRap = (string) $request->input('ma_rap', 'RAP01');
        $cinema = $this->roomRepo->upsertCinema([
            'ma_rap' => $maRap,
            'ten_rap' => trim((string) $request->input('ten_rap', '')) ?: 'CGV '.$maRap,
            'thanh_pho' => trim((string) $request->input('thanh_pho', '')) ?: 'TP. Hồ Chí Minh',
            'dia_chi' => trim((string) $request->input('dia_chi', '')) ?: 'Đang cập nhật địa chỉ',
            'so_dien_thoai' => trim((string) $request->input('so_dien_thoai', '')) ?: '19006017',
            'phu_thu_rap' => (int) $request->input('phu_thu_rap', 0),
        ]);

        return redirect()->route($redirectRoute)
            ->with('toast_success', "Đã lưu cụm rạp {$cinema->ten_rap}.");
    }

    public function notifications(): View
    {
        return view('admin.notifications', [
            'specs' => CgvFormat::systemModals(),
            'staffName' => session('auth_staff_name', 'Phạm Tuấn'),
            'staffSub' => session('auth_staff_sub', 'Quản lý rạp'),
        ]);
    }
}

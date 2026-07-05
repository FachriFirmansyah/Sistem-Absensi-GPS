/**
 * Main application client-side script
 */
document.addEventListener('DOMContentLoaded', () => {

    // 1. Theme Manager
    const themeToggleBtn = document.getElementById('theme-toggle');
    if (themeToggleBtn) {
        const savedTheme = localStorage.getItem('theme') || 'dark';
        if (savedTheme === 'light') {
            document.body.classList.add('light-theme');
            themeToggleBtn.innerHTML = '🌙';
        } else {
            document.body.classList.remove('light-theme');
            themeToggleBtn.innerHTML = '☀️';
        }

        themeToggleBtn.addEventListener('click', () => {
            document.body.classList.toggle('light-theme');
            const isLight = document.body.classList.contains('light-theme');
            localStorage.setItem('theme', isLight ? 'light' : 'dark');
            themeToggleBtn.innerHTML = isLight ? '🌙' : '☀️';
        });
    }

    // 2. Mobile Sidebar Toggle
    const toggleSidebarBtn = document.getElementById('toggle-sidebar');
    const sidebar = document.querySelector('.sidebar');
    if (toggleSidebarBtn && sidebar) {
        toggleSidebarBtn.addEventListener('click', (e) => {
            e.stopPropagation();
            sidebar.classList.toggle('open');
        });

        document.addEventListener('click', (e) => {
            if (sidebar.classList.contains('open') && !sidebar.contains(e.target) && e.target !== toggleSidebarBtn) {
                sidebar.classList.remove('open');
            }
        });
    }

    // 3. Geolocation Attendance Handler
    const attendanceForm = document.getElementById('attendance-form');
    if (!attendanceForm) return;

    const schoolLatEl    = document.getElementById('school-lat');
    if (!schoolLatEl) return; // Not on attendance page

    const schoolLngEl    = document.getElementById('school-lng');
    const schoolRadiusEl = document.getElementById('school-radius');

    const schoolLat     = parseFloat(schoolLatEl.value);
    const schoolLng     = parseFloat(schoolLngEl.value);
    const allowedRadius = parseFloat(schoolRadiusEl.value);

    const submitBtn     = document.getElementById('submit-btn');
    const gpsLatInput   = document.getElementById('gps-lat');
    const gpsLngInput   = document.getElementById('gps-lng');
    const uiLat         = document.getElementById('ui-latitude');
    const uiLng         = document.getElementById('ui-longitude');
    const uiDistance    = document.getElementById('ui-distance');
    const uiStatusBadge = document.getElementById('ui-status-badge');
    const uiStatusText  = document.getElementById('ui-status-text');

    if (!navigator.geolocation) {
        if (uiStatusBadge) uiStatusBadge.innerHTML = '<span class="badge badge-danger">&#x2716; Tidak Didukung</span>';
        if (uiStatusText)  uiStatusText.innerHTML  = '<span class="text-danger">Browser Anda tidak mendukung Geolocation.</span>';
        return;
    }

    navigator.geolocation.watchPosition(
        (position) => {
            const userLat = position.coords.latitude;
            const userLng = position.coords.longitude;

            // Isi hidden input yang akan dikirim ke PHP saat submit
            if (gpsLatInput) gpsLatInput.value = userLat;
            if (gpsLngInput) gpsLngInput.value = userLng;

            // Update tampilan koordinat user
            if (uiLat) uiLat.textContent = userLat.toFixed(7);
            if (uiLng) uiLng.textContent = userLng.toFixed(7);

            // Hitung jarak ke sekolah
            const distance = calculateDistance(userLat, userLng, schoolLat, schoolLng);
            if (uiDistance) uiDistance.textContent = distance.toFixed(1) + ' meter';

            // Update status & tombol berdasarkan radius admin
            if (distance <= allowedRadius) {
                if (submitBtn) submitBtn.removeAttribute('disabled');
                if (uiStatusBadge) uiStatusBadge.innerHTML = '<span class="badge badge-success">&#x2714; Dalam Radius</span>';
                if (uiStatusText)  uiStatusText.innerHTML  = '<span class="text-success">&#x2714; Lokasi valid. Silakan kirim absensi Anda.</span>';
            } else {
                if (submitBtn) submitBtn.setAttribute('disabled', 'true');
                if (uiStatusBadge) uiStatusBadge.innerHTML = '<span class="badge badge-danger">&#x2716; Di Luar Radius</span>';
                if (uiStatusText)  uiStatusText.innerHTML  = `<span class="text-danger">&#x2716; Lokasi di luar radius! Jarak Anda: ${distance.toFixed(1)}m. Batas: ${allowedRadius}m.</span>`;
            }
        },
        (error) => {
            console.error('GPS error:', error);
            let errMsg = 'Gagal mendapatkan lokasi GPS.';
            if (error.code === error.PERMISSION_DENIED) {
                errMsg = 'Izin GPS ditolak. Aktifkan izin lokasi di browser Anda.';
            } else if (error.code === error.TIMEOUT) {
                errMsg = 'Waktu habis. Pastikan GPS aktif dan coba lagi.';
            }
            if (uiStatusBadge) uiStatusBadge.innerHTML = '<span class="badge badge-danger">&#x2716; GPS Error</span>';
            if (uiStatusText)  uiStatusText.innerHTML  = `<span class="text-danger">&#x2716; ${errMsg}</span>`;
            if (submitBtn) submitBtn.setAttribute('disabled', 'true');
        },
        { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
});

/**
 * Haversine formula — hitung jarak dua koordinat dalam meter
 */
function calculateDistance(lat1, lon1, lat2, lon2) {
    const R = 6371000;
    const dLat = deg2rad(lat2 - lat1);
    const dLon = deg2rad(lon2 - lon1);
    const a =
        Math.sin(dLat / 2) * Math.sin(dLat / 2) +
        Math.cos(deg2rad(lat1)) * Math.cos(deg2rad(lat2)) *
        Math.sin(dLon / 2) * Math.sin(dLon / 2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    return R * c;
}

function deg2rad(deg) {
    return deg * (Math.PI / 180);
}

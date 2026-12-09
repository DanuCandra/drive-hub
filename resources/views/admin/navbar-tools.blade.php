<!-- Style Switcher -->
                <li class="nav-item dropdown">
                  <a
                    class="nav-link dropdown-toggle hide-arrow btn btn-icon btn-text-secondary rounded-pill"
                    id="nav-theme"
                    href="#" aria-label="Tema tampilan"
                    data-bs-toggle="dropdown">
                    <i class="icon-base ti tabler-sun icon-22px theme-icon-active text-heading"></i>
                    <span class="d-none ms-2" id="nav-theme-text">Tema tampilan</span>
                  </a>
                  <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="nav-theme-text">
                    <li>
                      <button
                        type="button"
                        class="dropdown-item align-items-center active"
                        data-bs-theme-value="light"
                        aria-pressed="true">
                        <span><i class="icon-base ti tabler-sun icon-22px me-3" data-icon="sun"></i>Terang</span>
                      </button>
                    </li>
                    <li>
                      <button
                        type="button"
                        class="dropdown-item align-items-center"
                        data-bs-theme-value="dark"
                        aria-pressed="false">
                        <span
                          ><i class="icon-base ti tabler-moon-stars icon-22px me-3" data-icon="moon-stars"></i
                          >Gelap</span
                        >
                      </button>
                    </li>
                    <li>
                      <button
                        type="button"
                        class="dropdown-item align-items-center"
                        data-bs-theme-value="system"
                        aria-pressed="false">
                        <span
                          ><i
                            class="icon-base ti tabler-device-desktop-analytics icon-22px me-3"
                            data-icon="device-desktop-analytics"></i
                          >Sistem</span
                        >
                      </button>
                    </li>
                  </ul>
                </li>
                <!-- / Style Switcher-->


<li class="nav-item dropdown-shortcuts navbar-dropdown dropdown">
    <a class="nav-link dropdown-toggle hide-arrow btn btn-icon btn-text-secondary rounded-pill" href="#" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Pintasan"><i class="icon-base ti tabler-layout-grid-add icon-22px text-heading"></i></a>
    <div class="dropdown-menu dropdown-menu-end p-0">
        <div class="dropdown-menu-header border-bottom"><div class="dropdown-header d-flex align-items-center py-3"><h6 class="mb-0 me-auto">Pintasan</h6></div></div>
        <div class="dropdown-shortcuts-list scrollable-container">
            @foreach ($navigation->where('enabled', true)->chunk(2) as $pair)
                <div class="row row-bordered overflow-visible g-0">
                    @foreach ($pair as $key => $item)
                        <div class="dropdown-shortcuts-item col"><span class="dropdown-shortcuts-icon rounded-circle mb-3"><x-admin.icon :name="$item['icon']" class="icon-base ti icon-26px text-heading" /></span><a class="stretched-link" href="{{ route('admin.workspace', ['role' => $role, 'section' => $key === 'overview' ? null : $key]) }}">{{ $item['label'] }}</a></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</li>
<li class="nav-item dropdown-notifications navbar-dropdown dropdown me-3 me-xl-2">
    <a class="nav-link dropdown-toggle hide-arrow btn btn-icon btn-text-secondary rounded-pill" href="#" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Notifikasi"><i class="icon-base ti tabler-bell icon-22px text-heading" aria-hidden="true"></i></a>
    <ul class="dropdown-menu dropdown-menu-end p-0">
        <li class="dropdown-menu-header border-bottom"><div class="dropdown-header d-flex align-items-center py-3"><h6 class="mb-0 me-auto">Notifikasi</h6></div></li>
        <li class="p-6 text-center text-body-secondary">Belum ada notifikasi</li>
    </ul>
</li>

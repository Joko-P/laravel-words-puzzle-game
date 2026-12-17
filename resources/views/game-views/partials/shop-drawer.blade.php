{{--
    Laci Toko di game screen (di-push ke stack content-overlay layout, jadi menempel di antara header dan footer).
    Tertutup: laci di luar sisi kanan, hanya "pembatas buku" Toko / Item yang terlihat. Isinya dibuat oleh JS game screen
    dari katalog (config/shop.php) dan data polling (shop). Tersembunyi seluruhnya kalau toko tidak aktif di game ini.
--}}
<div class="shop-drawer d-none" id="shopDrawer">
    <div class="shop-drawer-tabs" role="tablist" aria-label="Toko">
        <button type="button" class="shop-tab shop-tab-shop" data-shop-tab="shop" role="tab" aria-controls="shopPane" title="Toko">
            <i class="bi bi-shop" aria-hidden="true"></i>
            <span class="shop-tab-label">Toko</span>
        </button>
        <button type="button" class="shop-tab shop-tab-items" data-shop-tab="items" role="tab" aria-controls="itemsPane" title="Item kamu">
            <i class="bi bi-backpack2-fill" aria-hidden="true"></i>
            <span class="shop-tab-label">Item</span>
            <span class="badge rounded-pill text-bg-danger shop-tab-badge d-none" id="shopItemsBadge"></span>
        </button>
    </div>
    <div class="shop-drawer-panel">
        <div class="shop-drawer-header d-flex flex-row align-items-center gap-2 px-3 py-2 border-bottom">
            <div class="flex-grow-1 min-w-0">
                <h5 class="m-0 fw-bold" id="shopDrawerTitle">Toko</h5>
                <p class="m-0 small text-muted">
                    Poinmu: <b class="text-body" id="shopMyScore">0</b>
                    · Item: <b class="text-body" id="shopHeldCount">0</b>/<span id="shopMaxItems">0</span>
                </p>
            </div>
            <button type="button" class="btn-close" id="shopDrawerClose" aria-label="Tutup"></button>
        </div>
        <div class="shop-drawer-body p-3">
            <div id="shopPane" role="tabpanel">
                <div class="alert alert-warning small py-2 mb-3 d-none" id="shopBuyNotice"></div>
                <div class="d-flex flex-column gap-3" id="shopCatalog"></div>
            </div>
            <div id="itemsPane" class="d-none" role="tabpanel">
                <div class="mb-3 d-none" id="itemsEffectsArea">
                    <h6 class="fw-bold mb-2">Efek Aktif</h6>
                    <div class="d-flex flex-column gap-1" id="itemsEffectsList"></div>
                </div>
                <h6 class="fw-bold mb-2">Item Kamu</h6>
                <div class="d-flex flex-column gap-2" id="itemsList"></div>
                <p class="small text-muted m-0 d-none" id="itemsEmpty">Belum punya item. Beli di <b>Toko</b><span id="itemsEmptyWhen" class="d-none"> saat bukan giliranmu</span>.</p>
            </div>
        </div>
    </div>
</div>

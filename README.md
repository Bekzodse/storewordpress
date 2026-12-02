# Jewelry Luxury Store — WordPress Child Theme (FONON Style)

Ushbu shablon tilla taqinchoqlar va zargarlik buyumlari e-commerce sayti uchun tayyorlangan.

## 1. Visual Studio Code (VS Code) da ochish va tahrirlash
1. `jewelry-luxury-theme.zip` arxivini oching (extract qiling).
2. VS Code dasturida `File -> Open Folder...` orqali `jewelry-luxury-theme` papkasini oching.
3. Fayllar tuzilmasi:
   - `style.css` — Barcha dizayn, ranglar, 3 ustunli katalog va mobil moslashuv.
   - `functions.php` — WooCommerce kartochka tuzilmasi, narx ierarxiyasi, texnik tavsif (Proba, Og'irligi, Tosh) va Telegram xabarnoma.
   - `inc/admin-settings.php` — WordPress Admin panelida **"Tilla Sozlamalari"** bo'limi.
   - `inc/header-footer-hooks.php` — Yuqori menyu, logotip, savatcha va pastki footer.
   - `assets/js/jewelry-store.js` — Sevimlilar (Wishlist), `+ / -` miqdor tugmalari va Tavsif akkordeoni.

## 2. WordPress'ga o'rnatish tartibi
1. Kompyuteringizda **LocalWP** (yoki XAMPP/Docker) orqali yangi WordPress sayt yarating.
2. WordPress Admin paneliga kiring: **Plugins -> Add New** dan **WooCommerce** plaginini o'rnating va faollashtiring.
3. **Appearance -> Themes -> Add New** bo'limidan **Astra** shablonini o'rnating (lekin faollashtirmang, u ota-shablon bo'lib turadi).
4. **Appearance -> Themes -> Add New -> Upload Theme** tugmasini bosib, ushbu `jewelry-luxury-theme.zip` faylini yuklang va **Activate** (Faollashtirish) tugmasini bosing.

## 3. Tavsiya etiladigan qo'shimcha plaginlar (To'liq funksional uchun)
- **Variation Swatches for WooCommerce** — Tilla rangi (Oq/Sariq), Proba (585/750), O'lchami va Og'irligini yumaloq tugmachalar qilib chiqarish uchun.
- **WOOF – Products Filter for WooCommerce** — Chap tomondagi kategoriya va narx slayder filtrlari uchun.
- **Payme / Click / Uzum WooCommerce** — Online to'lov tranzaksiyalari uchun.

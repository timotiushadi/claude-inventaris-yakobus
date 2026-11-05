import type { driver as createDriver } from 'driver.js';

export type DriverFactory = typeof createDriver;

/**
 * SATU-SATUNYA tempat pustaka tur dimuat (ADR-0014): impor dinamis
 * `driver.js`, lembar gaya bawaannya, dan skin kita
 * (`resources/css/tour.css`). Dipanggil hanya dari penangan klik tombol
 * Bantuan, jadi chunk-nya tidak ikut bundel entri. Urutan CSS: bawaan dulu,
 * skin sesudahnya. Setiap selektor skin diawali `.driver-popover.yakobus-tour`
 * (0,3,0 ke atas) supaya menang atas aturan keadaan `driver.css` (`:focus`,
 * `:hover`, 0,2,0) tanpa bergantung urutan sisip. Dijaga `tour-static.test.ts`.
 */
export async function loadDriver(): Promise<DriverFactory> {
    const library = import('driver.js');
    const baseStyles = import('driver.js/dist/driver.css');
    const skin = import('../../../css/tour.css');

    await Promise.all([baseStyles, skin]);

    return (await library).driver;
}

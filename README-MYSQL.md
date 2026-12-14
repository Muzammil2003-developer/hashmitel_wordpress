# ISP360 WordPress — MySQL Version (XAMPP)

WordPress + Astra + Elementor + Premium Addons homepage, MySQL database ke sath.
Design, Elementor pages, images sab included hain. SQLite hata diya gaya hai.

## XAMPP par chalane ke steps

1. XAMPP Control Panel mein **Apache** aur **MySQL** start karein.
2. Browser mein `http://localhost/phpmyadmin` kholein.
3. **New** par click karke database banayein: naam `isp360`, collation `utf8mb4_unicode_ci`.
4. Database `isp360` select karke **Import** tab mein jayein, file `isp360-mysql.sql` choose karke **Go** dabayein.
5. Zip extract karein aur andar wala `wordpress` folder XAMPP ke `htdocs` mein copy karein
   (path banega: `C:\xampp\htdocs\wordpress`).
6. Browser mein kholein: `http://localhost/wordpress`
7. Admin panel: `http://localhost/wordpress/wp-admin`
   - Username: `admin`
   - Password: `Admin@123` (pehle login ke baad change kar lein)

## Database settings (wp-config.php)

```php
define('DB_NAME','isp360');
define('DB_USER','root');
define('DB_PASSWORD','');        // XAMPP default khali hota hai
define('DB_HOST','localhost');
```

Hosting par lagana ho to hosting panel se database bana kar yehi 4 lines
hosting wale database name / user / password se change kar dein, aur
`isp360-mysql.sql` wahan phpMyAdmin se import kar dein.

## Notes

- Site URL dynamic hai: jis address par kholenge (localhost/wordpress ya domain),
  site usi par chalegi. Database mein siteurl `http://localhost/wordpress` set hai.
- SQL file zip ke root mein bhi hai aur `wordpress` folder ke andar bhi.
- Test kiya gaya hai: MariaDB (MySQL compatible) mein dump import karke
  homepage 200 OK, Elementor design aur hero carousel working.

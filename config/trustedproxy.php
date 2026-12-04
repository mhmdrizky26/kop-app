<?php

return [

    /*
    | Alamat proxy di depan aplikasi (Cloudflare, load balancer, ngrok) yang header X-Forwarded-*-nya
    | dipercaya, dipisah koma. Kosongkan jika pengunjung langsung ke web server. "*" mempercayai pemanggil
    | mana pun, jadi hanya aman bila server tidak bisa diakses selain lewat proxy.
    */
    'proxies' => env('TRUSTED_PROXIES'),

];

<?php

return [
    'national_holidays' => [
        // https://setkab.go.id/pemerintah-tetapkan-hari-libur-nasional-dan-cuti-bersama-tahun-2025/
        2025 => [
            '01-01', '01-27', '01-29', '03-29', '03-31', '04-01', '04-18', '04-20',
            '05-01', '05-12', '05-29', '06-01', '06-06', '06-27', '08-17', '09-05', '12-25',
        ],
        // https://www.setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2026
        2026 => [
            '01-01', '01-16', '02-17', '03-19', '03-21', '03-22', '04-03', '04-05',
            '05-01', '05-14', '05-27', '05-31', '06-01', '06-16', '08-17', '08-25', '12-25',
        ],
        // https://www.setneg.go.id/baca/index/inilah_skb_3_menteri_libur_nasional_dan_cuti_bersama_2027/
        2027 => [
            '01-01', '01-05', '02-06', '03-08', '03-10', '03-11', '03-26', '03-28', '05-01',
            '05-06', '05-17', '05-20', '06-01', '06-06', '08-15', '08-17', '12-25', '12-26',
        ],
    ],

    'collective_leave' => [
        // https://www.setneg.go.id/baca/index/sambut_hut_ke_80_kemerdekaan_ri_pemerintah_tetapkan_18_agustus_2025_sebagai_cuti_bersama
        2025 => ['01-28', '03-28', '04-02', '04-03', '04-04', '04-07', '05-13', '05-30', '06-09', '08-18', '12-26'],
        2026 => ['02-16', '03-18', '03-20', '03-23', '03-24', '05-15', '05-28', '12-24'],
        2027 => ['02-05', '03-09', '03-12', '03-15', '03-25', '05-18', '05-19', '12-24'],
    ],

    'extra_holidays' => array_filter(array_map('trim', explode(',', (string) env('SNP_EXTRA_NON_WORKING_DATES', '')))),
    'workdays_during_collective_leave' => array_filter(array_map('trim', explode(',', (string) env('SNP_WORK_ON_COLLECTIVE_LEAVE_DATES', '')))),
];

<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class NotificationTypeSeeder extends Seeder
{
    public function run(): void
    {
        DB::table('notification_types')->insert(['name' => 'Goedgekeurd']);
        DB::table('notification_types')->insert(['name' => 'Afgekeurd']);
        DB::table('notification_types')->insert(['name' => 'Onvoorziene afwezigheid Ziekmelding']);
        DB::table('notification_types')->insert(['name' => 'Onvoorziene afwezigheid Verlofaanvraag']);
        DB::table('notification_types')->insert(['name' => 'Onvoorziene afwezigheid Persoonlijke dag']);
        DB::table('notification_types')->insert(['name' => 'Herinnering']);
    }
}

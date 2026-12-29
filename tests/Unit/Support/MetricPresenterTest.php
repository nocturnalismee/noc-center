<?php

namespace Tests\Unit\Support;

use App\Support\MetricPresenter;
use Tests\TestCase;

class MetricPresenterTest extends TestCase
{
    /**
     * The quota table keeps the old `number()` fallback for non-numeric
     * scalar values: the formatted string is stored at collection and shown
     * verbatim, so text such as "1.5 GB" survives instead of losing its unit.
     */
    public function test_quota_used_gb_keeps_the_text_fallback_for_non_numeric_values(): void
    {
        $group = MetricPresenter::groups([
            'diskquota.top.alice.used_gb' => '1.5 GB',
        ]);

        $this->assertSame([
            ['user' => 'alice', 'used_gb' => '1.5 GB'],
        ], $group['quota']['top']);
    }

    public function test_expected_stopped_services_are_marked_ignored_and_others_stay_critical(): void
    {
        $group = MetricPresenter::groups([
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 1,
            'service.mailman.running' => 0,
            'service.httpd.installed' => 1,
            'service.httpd.enabled' => 1,
            'service.httpd.running' => 0,
        ], ['mailman']);

        $services = collect($group['services'])->keyBy('name');

        $this->assertSame('ignored', $services['mailman']['severity']);
        $this->assertSame('critical', $services['httpd']['severity']);
    }

    public function test_an_expected_service_that_is_disabled_is_not_marked_ignored(): void
    {
        $group = MetricPresenter::groups([
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 0,
            'service.mailman.running' => 0,
        ], ['mailman']);

        $this->assertSame('critical', $group['services'][0]['severity']);
    }

    public function test_an_expected_service_that_is_running_stays_ok(): void
    {
        $group = MetricPresenter::groups([
            'service.mailman.installed' => 1,
            'service.mailman.enabled' => 1,
            'service.mailman.running' => 1,
        ], ['mailman']);

        $this->assertSame('ok', $group['services'][0]['severity']);
    }

    public function test_quota_used_gb_formats_numeric_values(): void
    {
        $group = MetricPresenter::groups([
            'diskquota.top.bob.used_gb' => 12.5,
        ]);

        $this->assertSame([
            ['user' => 'bob', 'used_gb' => '13.4 GB'],
        ], $group['quota']['top']);
    }

    public function test_smart_values_use_readable_units(): void
    {
        $group = MetricPresenter::groups([
            'smart.disk.sda.power_on_hours' => 22279,
            'smart.disk.sda.written_gb' => 117342.2,
        ]);

        $this->assertSame('928d', $group['smart']['disks'][0]['power_on_hours']);
        $this->assertSame('22279 hours', $group['smart']['disks'][0]['power_on_hours_title']);
        $this->assertSame('117.3 TB', $group['smart']['disks'][0]['written_gb']);
    }

    public function test_smart_disk_model_and_serial_are_presented(): void
    {
        $group = MetricPresenter::groups([
            'smart.disk.sda_0.model' => 'Samsung SSD 870 EVO 1TB',
            'smart.disk.sda_0.serial' => 'S6P5NL0W105079L',
            'smart.disk.sda_0.health_pct' => 76,
        ]);

        $this->assertSame('Samsung SSD 870 EVO 1TB', $group['smart']['disks'][0]['model']);
        $this->assertSame('S6P5NL0W105079L', $group['smart']['disks'][0]['serial']);
        $this->assertSame('76%', $group['smart']['disks'][0]['health_pct']);
    }

    public function test_smart_ok_status_with_only_unknown_disks_is_unavailable(): void
    {
        $group = MetricPresenter::groups([
            'smart.status' => 'ok',
            'smart.disks' => 1,
            'smart.disk.sda.health' => 'UNKNOWN',
        ]);

        $this->assertSame('unavailable', $group['smart']['status']);
        $this->assertSame('Unavailable', $group['smart']['status_label']);
    }

    public function test_smart_raid_member_keys_display_with_a_colon(): void
    {
        $group = MetricPresenter::groups([
            'smart.status' => 'ok',
            'smart.disk.sda_0.health' => 'PASSED',
        ]);

        $this->assertSame('sda:0', $group['smart']['disks'][0]['device']);
        $this->assertSame('Healthy', $group['smart']['status_label']);
    }

    public function test_quota_top_is_sorted_by_numeric_value_descending(): void
    {
        $group = MetricPresenter::groups([
            'diskquota.top.small.used_gb' => 2,
            'diskquota.top.large.used_gb' => 30,
            'diskquota.top.middle.used_gb' => 12.5,
        ]);

        $this->assertSame(['large', 'middle', 'small'], array_column($group['quota']['top'], 'user'));
    }
}

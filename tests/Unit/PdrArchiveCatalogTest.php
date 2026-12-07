<?php

namespace Tests\Unit;

use App\Support\PdrArchiveCatalog;
use PHPUnit\Framework\TestCase;

class PdrArchiveCatalogTest extends TestCase
{
    public function test_inspections_use_alternate_cd_when_original_center_is_empty(): void
    {
        foreach (['973787','1218850'] as $form) {
            $fields=['fecha_'=>'2026-11-12','cd'=>'CCU MODELO'];
            $c=PdrArchiveCatalog::context($form,['create_time'=>'2026-11-12'],fn($k)=>$fields[$k]??'');
            $this->assertSame('CCU MODELO',$c['pdr_cd']);
        }
    }

    public function test_historical_and_new_records_use_new_folders_and_the_activity_month(): void
    {
        $fields=['fecha'=>'2026-10-01','cd'=>'CD Norte'];
        $get=fn($key)=>$fields[$key]??'';
        $old=PdrArchiveCatalog::context('1179842',['create_time'=>'2026-11-30 23:59:59'],$get);
        $this->assertSame('2026-12',$old['pdr_archive_version']);
        $this->assertSame('10',$old['pdr_mes']);
        $new=PdrArchiveCatalog::context('1179842',['create_time'=>'2026-12-01 00:00:00'],$get);
        $this->assertSame('2026-12',$new['pdr_archive_version']);
        $this->assertSame('10',$new['pdr_mes']);
        $this->assertSame('2026-10-01',$new['pdr_fecha']);
    }

    public function test_security_alert_folder_uses_creation_year_and_month_and_preserves_event_filename_date(): void
    {
        $fields=['fecha'=>'2025-01-08 09:00','cd'=>'Centro'];
        $c=PdrArchiveCatalog::context('1213825',['create_time'=>'2026-11-26 16:26:25'],fn($k)=>$fields[$k]??'');
        $this->assertSame('2026',$c['pdr_anio']);
        $this->assertSame('11',$c['pdr_mes']);
        $this->assertSame('2025-01-08',$c['pdr_fecha']);
        $c=PdrArchiveCatalog::context('1213825',['create_time'=>'2027-01-01 00:01:00'],fn($k)=>$fields[$k]??'');
        $this->assertSame('2027',$c['pdr_anio']);
        $this->assertSame('01',$c['pdr_mes']);
    }

    public function test_security_alert_does_not_fall_back_to_event_date_when_creation_is_invalid(): void
    {
        $this->expectException(\RuntimeException::class);
        PdrArchiveCatalog::context('1213825',[],fn($k)=>$k==='fecha'?'2026-12-01':'Centro');
    }

    public function test_all_17_forms_have_a_complete_non_overlapping_mapping(): void
    {
        $forms=PdrArchiveCatalog::forms();
        $this->assertCount(17,$forms);
        $this->assertCount(17,array_unique(array_column($forms,0)));
        foreach($forms as $id=>$f){
            $fields=[$f[1]=>'2026-12-07'];
            foreach($f[2] as $k)$fields[$k]='Centro';
            foreach($f[3] as $keys)foreach($keys as $k)$fields[$k]='Identificación';
            $c=PdrArchiveCatalog::context((string)$id,['create_time'=>'2026-12-07'],fn($k)=>$fields[$k]??'');
            $this->assertSame('2026-12-07',$c['pdr_fecha']);
            $this->assertArrayHasKey('pdr_parte_1',$c);
        }
    }

    public function test_primary_inspector_is_not_the_second_participant(): void
    {
        $fields=['fecha_'=>'2026-12-04','centro_de_distribucion'=>'Centro','atributo'=>'Principal','nombre'=>'Segundo','areas_inspeccionadas_'=>'Bodega'];
        $c=PdrArchiveCatalog::context('1218850',['create_time'=>'2026-12-04'],fn($k)=>$fields[$k]??'');
        $this->assertSame('Principal',$c['pdr_parte_1']);
        $this->assertSame('Bodega',$c['pdr_parte_2']);
    }

    public function test_manual_worker_does_not_reuse_old_reference(): void
    {
        $fields=['fecha_del_accidente'=>'2026-12-04','trabajador_en_talana'=>'No','nombre_del_lesionado'=>'Referencia anterior','nombre_trabajador'=>'Manual','centro_de_trabajo'=>'Anterior','cd'=>'Actual'];
        $c=PdrArchiveCatalog::context('973785',['create_time'=>'2026-12-04'],fn($k)=>$fields[$k]??'');
        $this->assertSame('Actual',$c['pdr_cd']);
        $this->assertSame('Manual',$c['pdr_parte_1']);
    }

    public function test_unresolved_center_is_an_error_not_a_uuid_folder(): void
    {
        $this->expectException(\RuntimeException::class);
        $fields=['fecha'=>'2026-12-04','cd'=>'12345678-1234-1234-1234-123456789012'];
        PdrArchiveCatalog::context('1213825',['create_time'=>'2026-12-04'],fn($k)=>$fields[$k]??'');
    }

    public function test_missing_activity_date_is_not_replaced_by_today(): void
    {
        $this->expectException(\RuntimeException::class);
        PdrArchiveCatalog::context('1213825',['create_time'=>'2026-12-04'],fn($k)=>'');
    }
}

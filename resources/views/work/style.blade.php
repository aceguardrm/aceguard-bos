@push('styles')
<style>
.ag-work-card{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:24px;margin-bottom:24px}
.ag-work-scroll{overflow-x:auto}
.ag-work-table{width:100%;border-collapse:collapse}
.ag-work-table th,.ag-work-table td{padding:14px;text-align:left;border-bottom:1px solid #e2e8f0;vertical-align:top}
.ag-work-table small{display:block;color:#64748b}
.ag-work-filters{display:flex;flex-wrap:wrap;gap:16px;align-items:end;margin:20px 0}
.ag-work-filters label{display:block;margin-bottom:6px}
.ag-work-filters select{padding:10px;border:1px solid #cbd5e1;border-radius:8px}
.ag-work-button{padding:11px 18px;border:0;border-radius:8px;background:#2563eb;color:white;cursor:pointer}
.ag-work-pages{display:flex;justify-content:space-between;gap:16px;margin-top:24px}
.ag-work-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:16px;margin:24px 0}
.ag-work-stat{background:#f8fafc;padding:18px;border-radius:12px}
.ag-work-stat strong{display:block;font-size:28px}
.ag-work-overdue{color:#b91c1c;font-weight:700}
@media print{
.ag-sidebar,.ag-content>header,.ag-header,.ag-work-no-print{display:none!important}
.ag-app,.ag-content{display:block!important;width:100%!important;margin:0!important}
main{padding:0!important}.ag-work-card{border:0;padding:12px;border-radius:0}
.ag-work-scroll{overflow:visible}.ag-work-table{font-size:10pt}
tr{break-inside:avoid}body{background:white!important;color:black!important}
}
</style>
@endpush
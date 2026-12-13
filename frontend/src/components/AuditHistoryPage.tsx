import { useCallback, useEffect, useState } from 'react';
import { Download, FileText, Printer, RefreshCw } from 'lucide-react';
import { apiError, auditLogApi, type AuditLog } from '../services/api';
import { Alert, Button, Card, FormField, Input } from './ui';
import { useLanguage } from '../i18n';

const formatDate = (value: string, locale: string) => new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' }).format(new Date(value));
const displayJson = (value: string | null) => value ? JSON.stringify(JSON.parse(value), null, 2) : '-';

export function AuditHistoryPage() {
  const { language } = useLanguage();
  const en = language === 'en';
  const tr = (id: string, english: string) => en ? english : id;
  const [filters, setFilters] = useState({ start_date: '', end_date: '', action: '', entity_type: '', query: '' });
  const [items, setItems] = useState<AuditLog[]>([]);
  const [loading, setLoading] = useState(false);
  const [exporting, setExporting] = useState(false);
  const [error, setError] = useState('');
  const [selected, setSelected] = useState<AuditLog | null>(null);

  const params = useCallback(() => Object.fromEntries(Object.entries(filters).filter(([, value]) => value)), [filters]);
  const load = useCallback(async () => {
    setLoading(true); setError('');
    try { setItems((await auditLogApi.list(params())).data); }
    catch (reason) { setError(apiError(reason)); }
    finally { setLoading(false); }
  }, [params]);

  useEffect(() => { void load(); }, [load]);

  const exportCsv = async () => {
    setExporting(true); setError('');
    try {
      const response = await auditLogApi.exportCsv(params());
      const url = URL.createObjectURL(new Blob([response.data], { type: 'text/csv;charset=utf-8' }));
      const link = document.createElement('a');
      link.href = url;
      link.download = response.headers['content-disposition']?.match(/filename="?([^";]+)"?/)?.[1] ?? 'riwayat-audit.csv';
      document.body.append(link); link.click(); link.remove(); URL.revokeObjectURL(url);
    } catch (reason) { setError(apiError(reason)); }
    finally { setExporting(false); }
  };

  return <div className="page-container">
    <div className="page-header no-print">
      <div><h1 className="page-title">{tr('Riwayat Perubahan', 'Change History')}</h1><p className="page-subtitle">{tr('Jejak aksi data. Filter menentukan data di layar, CSV, dan cetak PDF.', 'Data action trail. Filters apply to screen, CSV, and print-to-PDF.')}</p></div>
      <div style={{ display: 'flex', gap: '0.5rem', flexWrap: 'wrap' }}>
        <Button variant="secondary" onClick={() => void load()} loading={loading}><RefreshCw size={16} /> {tr('Muat Ulang', 'Refresh')}</Button>
        <Button variant="secondary" onClick={() => window.print()}><Printer size={16} /> {tr('Cetak / PDF', 'Print / PDF')}</Button>
        <Button onClick={() => void exportCsv()} loading={exporting}><Download size={16} /> {tr('Ekspor CSV', 'Export CSV')}</Button>
      </div>
    </div>
    {error && <Alert tone="danger">{error}</Alert>}
    <Card title={tr('Filter Riwayat', 'History Filters')} className="no-print">
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(180px, 1fr))', gap: '1rem', alignItems: 'end' }}>
        <FormField label={tr('Tanggal mulai', 'Start date')}><Input type="date" value={filters.start_date} onChange={(e) => setFilters({ ...filters, start_date: e.target.value })} /></FormField>
        <FormField label={tr('Tanggal akhir', 'End date')}><Input type="date" value={filters.end_date} onChange={(e) => setFilters({ ...filters, end_date: e.target.value })} /></FormField>
        <FormField label={tr('Aksi', 'Action')}><Input value={filters.action} placeholder="POST_RETURN" onChange={(e) => setFilters({ ...filters, action: e.target.value })} /></FormField>
        <FormField label={tr('Modul', 'Module')}><Input value={filters.entity_type} placeholder="CUSTOMER_RETURN" onChange={(e) => setFilters({ ...filters, entity_type: e.target.value })} /></FormField>
        <FormField label={tr('Cari pengguna, alasan, atau ID', 'Search user, reason, or ID')}><Input value={filters.query} onChange={(e) => setFilters({ ...filters, query: e.target.value })} /></FormField>
      </div>
    </Card>
    <Card title={tr(`Hasil (${items.length})`, `Results (${items.length})`)}>
      {loading ? <p>{tr('Memuat riwayat...', 'Loading history...')}</p> : !items.length ? <p>{tr('Tidak ada riwayat sesuai filter.', 'No history matches filters.')}</p> : <div style={{ overflowX: 'auto' }}><table className="data-table"><thead><tr><th>{tr('Waktu', 'Time')}</th><th>{tr('Pengguna', 'User')}</th><th>{tr('Aksi', 'Action')}</th><th>{tr('Modul', 'Module')}</th><th>{tr('Alasan', 'Reason')}</th><th className="no-print">{tr('Detail', 'Detail')}</th></tr></thead><tbody>{items.map((item) => <tr key={item.id}><td>{formatDate(item.created_at, en ? 'en-US' : 'id-ID')}</td><td>{item.actor_name ?? 'System'}</td><td>{item.action}</td><td>{item.entity_type}</td><td>{item.reason ?? '-'}</td><td className="no-print"><Button variant="ghost" onClick={() => setSelected(item)}><FileText size={16} /> {tr('Lihat', 'View')}</Button></td></tr>)}</tbody></table></div>}
    </Card>
    {selected && <Card title={tr('Detail Perubahan', 'Change Detail')} action={<Button variant="ghost" onClick={() => setSelected(null)}>{tr('Tutup', 'Close')}</Button>}><p><strong>{tr('ID Entitas', 'Entity ID')}:</strong> {selected.entity_id}</p><p><strong>{tr('Sebelum', 'Before')}:</strong></p><pre>{displayJson(selected.old_value)}</pre><p><strong>{tr('Sesudah', 'After')}:</strong></p><pre>{displayJson(selected.new_value)}</pre></Card>}
  </div>;
}

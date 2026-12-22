import { useEffect, useState } from 'react'
import { Plus, Search, Pencil, Trash2, X } from 'lucide-react'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'

const EMPTY_FORM = {
  asset_tag: '',
  name: '',
  category: 'Laptop',
  brand: '',
  model: '',
  serial_number: '',
  status: 'available',
  purchase_date: '',
  warranty_expiry: '',
  location: '',
  assigned_to: '',
  notes: '',
}

const STATUS_STYLES = {
  available: 'bg-emerald-500/15 text-emerald-400',
  assigned: 'bg-sky-500/15 text-sky-400',
  in_repair: 'bg-amber-500/15 text-amber-400',
  retired: 'bg-slate-700 text-slate-300',
}

const formatLabel = (text) =>
  text ? text.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : ''

export default function AssetsPage() {
  const { user } = useAuth()
  const canManage = user?.role === 'admin' || user?.role === 'technician'
  const isAdmin = user?.role === 'admin'

  const [assets, setAssets] = useState([])
  const [users, setUsers] = useState([])
  const [loading, setLoading] = useState(true)

  // Filters
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')

  // Modal state
  const [modalOpen, setModalOpen] = useState(false)
  const [editingAsset, setEditingAsset] = useState(null)
  const [form, setForm] = useState(EMPTY_FORM)
  const [formError, setFormError] = useState('')
  const [saving, setSaving] = useState(false)

  const fetchAssets = async () => {
    setLoading(true)
    try {
      const params = {}
      if (search) params.search = search
      if (statusFilter) params.status = statusFilter
      const res = await api.get('/assets', { params })
      setAssets(res.data.data)
    } finally {
      setLoading(false)
    }
  }

  // Only IT staff need the users dropdown for assigning assets
  useEffect(() => {
    if (!canManage) return
    api.get('/users').then((res) => setUsers(res.data.data))
  }, [canManage])

  // Re-fetch assets whenever search or status filter changes
  useEffect(() => {
    const timer = setTimeout(() => {
      fetchAssets()
    }, 250) // small debounce so we don't call API on every single keystroke
    return () => clearTimeout(timer)
  }, [search, statusFilter])

  const openCreateModal = () => {
    setEditingAsset(null)
    setForm(EMPTY_FORM)
    setFormError('')
    setModalOpen(true)
  }

  const openEditModal = (asset) => {
    setEditingAsset(asset)
    setForm({
      asset_tag: asset.asset_tag || '',
      name: asset.name || '',
      category: asset.category || 'Laptop',
      brand: asset.brand || '',
      model: asset.model || '',
      serial_number: asset.serial_number || '',
      status: asset.status || 'available',
      // Slice first 10 chars ("YYYY-MM-DD") for HTML date inputs
      purchase_date: asset.purchase_date ? asset.purchase_date.slice(0, 10) : '',
      warranty_expiry: asset.warranty_expiry ? asset.warranty_expiry.slice(0, 10) : '',
      location: asset.location || '',
      assigned_to: asset.assigned_to ? String(asset.assigned_to) : '',
      notes: asset.notes || '',
    })
    setFormError('')
    setModalOpen(true)
  }

  const handleChange = (e) => {
    setForm({ ...form, [e.target.name]: e.target.value })
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setSaving(true)

    // Convert empty strings for optional fields into null for Laravel/MySQL
    const payload = {
      ...form,
      brand: form.brand || null,
      model: form.model || null,
      serial_number: form.serial_number || null,
      purchase_date: form.purchase_date || null,
      warranty_expiry: form.warranty_expiry || null,
      location: form.location || null,
      assigned_to: form.assigned_to ? Number(form.assigned_to) : null,
      notes: form.notes || null,
    }

    try {
      if (editingAsset) {
        await api.put(`/assets/${editingAsset.id}`, payload)
      } else {
        await api.post('/assets', payload)
      }
      setModalOpen(false)
      fetchAssets()
    } catch (err) {
      const errors = err.response?.data?.errors
      if (errors) {
        setFormError(Object.values(errors)[0][0])
      } else {
        setFormError(err.response?.data?.message || 'Could not save asset.')
      }
    } finally {
      setSaving(false)
    }
  }

  const handleDelete = async (asset) => {
    if (!window.confirm(`Delete asset ${asset.asset_tag} (${asset.name})?`)) return
    try {
      await api.delete(`/assets/${asset.id}`)
      fetchAssets()
    } catch (err) {
      alert(err.response?.data?.message || 'Failed to delete asset.')
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-white">IT Assets</h2>
          <p className="text-sm text-slate-400">Track laptops, monitors, printers, and equipment assignments</p>
        </div>

        {canManage && (
          <button
            onClick={openCreateModal}
            className="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-sm transition cursor-pointer"
          >
            <Plus className="w-4 h-4" />
            Add Asset
          </button>
        )}
      </div>

      {/* Search & Filter Bar */}
      <div className="flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search by tag, name, brand, serial number..."
            className="w-full pl-10 pr-4 py-2.5 rounded-lg bg-slate-900 border border-slate-800 text-sm text-white focus:outline-none focus:border-sky-500"
          />
        </div>

        <select
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="px-3.5 py-2.5 rounded-lg bg-slate-900 border border-slate-800 text-sm text-white focus:outline-none focus:border-sky-500"
        >
          <option value="">All Statuses</option>
          <option value="available">Available</option>
          <option value="assigned">Assigned</option>
          <option value="in_repair">In Repair</option>
          <option value="retired">Retired</option>
        </select>
      </div>

      {/* Assets Table */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-slate-400 bg-slate-900/50">
                <th className="px-4 py-3">Asset Tag</th>
                <th className="px-4 py-3">Name & Brand</th>
                <th className="px-4 py-3">Category</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3">Assigned To</th>
                <th className="px-4 py-3">Location</th>
                {canManage && <th className="px-4 py-3 text-right">Actions</th>}
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {loading ? (
                <tr>
                  <td colSpan={canManage ? 7 : 6} className="px-4 py-8 text-center text-slate-400">
                    Loading assets...
                  </td>
                </tr>
              ) : assets.length === 0 ? (
                <tr>
                  <td colSpan={canManage ? 7 : 6} className="px-4 py-8 text-center text-slate-400">
                    No assets found.
                  </td>
                </tr>
              ) : (
                assets.map((asset) => (
                  <tr key={asset.id} className="hover:bg-slate-800/40">
                    <td className="px-4 py-3.5 font-mono text-sky-400 font-medium">
                      {asset.asset_tag}
                    </td>
                    <td className="px-4 py-3.5">
                      <p className="font-medium text-white">{asset.name}</p>
                      <p className="text-xs text-slate-400">
                        {[asset.brand, asset.serial_number].filter(Boolean).join(' · ') || '—'}
                      </p>
                    </td>
                    <td className="px-4 py-3.5 text-slate-300">{asset.category}</td>
                    <td className="px-4 py-3.5">
                      <span
                        className={`px-2.5 py-1 text-xs font-medium rounded-full ${
                          STATUS_STYLES[asset.status] || 'bg-slate-800 text-slate-300'
                        }`}
                      >
                        {formatLabel(asset.status)}
                      </span>
                    </td>
                    <td className="px-4 py-3.5 text-slate-300">
                      {asset.assigned_user ? asset.assigned_user.name : <span className="text-slate-500">Unassigned</span>}
                    </td>
                    <td className="px-4 py-3.5 text-slate-400">{asset.location || '—'}</td>
                    {canManage && (
                      <td className="px-4 py-3.5 text-right">
                        <div className="inline-flex items-center gap-1">
                          <button
                            onClick={() => openEditModal(asset)}
                            title="Edit asset"
                            className="p-2 rounded-lg text-slate-400 hover:text-sky-400 hover:bg-slate-800 cursor-pointer"
                          >
                            <Pencil className="w-4 h-4" />
                          </button>
                          {isAdmin && (
                            <button
                              onClick={() => handleDelete(asset)}
                              title="Delete asset"
                              className="p-2 rounded-lg text-slate-400 hover:text-red-400 hover:bg-slate-800 cursor-pointer"
                            >
                              <Trash2 className="w-4 h-4" />
                            </button>
                          )}
                        </div>
                      </td>
                    )}
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Add / Edit Asset Modal */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4">
          <div className="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto p-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-lg font-bold text-white">
                {editingAsset ? `Edit ${editingAsset.asset_tag}` : 'Add New IT Asset'}
              </h3>
              <button
                onClick={() => setModalOpen(false)}
                className="p-1.5 rounded-lg text-slate-400 hover:text-white hover:bg-slate-800 cursor-pointer"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            {formError && (
              <div className="mb-4 p-3 rounded-lg bg-red-500/10 border border-red-500/30 text-red-400 text-sm">
                {formError}
              </div>
            )}

            <form onSubmit={handleSubmit} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Asset Tag *</label>
                  <input
                    name="asset_tag"
                    required
                    value={form.asset_tag}
                    onChange={handleChange}
                    placeholder="AST-0004"
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Asset Name *</label>
                  <input
                    name="name"
                    required
                    value={form.name}
                    onChange={handleChange}
                    placeholder="MacBook Pro 14"
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Category *</label>
                  <select
                    name="category"
                    value={form.category}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  >
                    <option value="Laptop">Laptop</option>
                    <option value="Desktop">Desktop</option>
                    <option value="Monitor">Monitor</option>
                    <option value="Printer">Printer</option>
                    <option value="Network">Network</option>
                    <option value="Peripheral">Peripheral</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Status</label>
                  <select
                    name="status"
                    value={form.status}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  >
                    <option value="available">Available</option>
                    <option value="assigned">Assigned</option>
                    <option value="in_repair">In Repair</option>
                    <option value="retired">Retired</option>
                  </select>
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Brand</label>
                  <input
                    name="brand"
                    value={form.brand}
                    onChange={handleChange}
                    placeholder="Apple, Dell, HP..."
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Serial Number</label>
                  <input
                    name="serial_number"
                    value={form.serial_number}
                    onChange={handleChange}
                    placeholder="SN-123456"
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Assigned To</label>
                  <select
                    name="assigned_to"
                    value={form.assigned_to}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  >
                    <option value="">Unassigned</option>
                    {users.map((u) => (
                      <option key={u.id} value={u.id}>
                        {u.name} ({u.role})
                      </option>
                    ))}
                  </select>
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Location</label>
                  <input
                    name="location"
                    value={form.location}
                    onChange={handleChange}
                    placeholder="HQ - 3rd Floor"
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Purchase Date</label>
                  <input
                    type="date"
                    name="purchase_date"
                    value={form.purchase_date}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Warranty Expiry</label>
                  <input
                    type="date"
                    name="warranty_expiry"
                    value={form.warranty_expiry}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  />
                </div>
              </div>

              <div>
                <label className="block text-xs text-slate-300 mb-1">Notes</label>
                <textarea
                  name="notes"
                  rows={2}
                  value={form.notes}
                  onChange={handleChange}
                  placeholder="Optional remarks..."
                  className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                />
              </div>

              <div className="flex justify-end gap-3 pt-2">
                <button
                  type="button"
                  onClick={() => setModalOpen(false)}
                  className="px-4 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-sm text-slate-200 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={saving}
                  className="px-4 py-2 rounded-lg bg-sky-500 hover:bg-sky-400 disabled:opacity-50 text-sm font-semibold text-slate-950 cursor-pointer"
                >
                  {saving ? 'Saving...' : editingAsset ? 'Save Changes' : 'Create Asset'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}
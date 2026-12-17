import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Plus, Search, MessageSquare, X } from 'lucide-react'
import api from '../api/axios'

const PRIORITY_STYLES = {
  low: 'bg-slate-700 text-slate-300',
  medium: 'bg-sky-500/15 text-sky-400',
  high: 'bg-amber-500/15 text-amber-400',
  urgent: 'bg-red-500/15 text-red-400',
}

const STATUS_STYLES = {
  open: 'bg-rose-500/15 text-rose-400',
  in_progress: 'bg-amber-500/15 text-amber-400',
  resolved: 'bg-emerald-500/15 text-emerald-400',
  closed: 'bg-slate-700 text-slate-300',
}

const EMPTY_FORM = {
  title: '',
  description: '',
  category: 'Hardware',
  priority: 'medium',
  asset_id: '',
}

const formatLabel = (text) =>
  text ? text.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : ''

export default function TicketsPage() {
  const [tickets, setTickets] = useState([])
  const [assets, setAssets] = useState([])
  const [loading, setLoading] = useState(true)

  // Filters
  const [search, setSearch] = useState('')
  const [statusFilter, setStatusFilter] = useState('')
  const [priorityFilter, setPriorityFilter] = useState('')

  // Create Ticket modal
  const [modalOpen, setModalOpen] = useState(false)
  const [form, setForm] = useState(EMPTY_FORM)
  const [formError, setFormError] = useState('')
  const [saving, setSaving] = useState(false)

  const fetchTickets = async () => {
    setLoading(true)
    try {
      const params = {}
      if (search) params.search = search
      if (statusFilter) params.status = statusFilter
      if (priorityFilter) params.priority = priorityFilter
      const res = await api.get('/tickets', { params })
      setTickets(res.data.data)
    } finally {
      setLoading(false)
    }
  }

  // Load assets once so users can optionally link a ticket to a broken laptop/printer
  useEffect(() => {
    api.get('/assets').then((res) => setAssets(res.data.data))
  }, [])

  useEffect(() => {
    const timer = setTimeout(() => {
      fetchTickets()
    }, 250)
    return () => clearTimeout(timer)
  }, [search, statusFilter, priorityFilter])

  const handleChange = (e) => {
    setForm({ ...form, [e.target.name]: e.target.value })
  }

  const handleSubmit = async (e) => {
    e.preventDefault()
    setFormError('')
    setSaving(true)

    try {
      await api.post('/tickets', {
        ...form,
        asset_id: form.asset_id ? Number(form.asset_id) : null,
      })
      setModalOpen(false)
      setForm(EMPTY_FORM)
      fetchTickets()
    } catch (err) {
      const errors = err.response?.data?.errors
      if (errors) {
        setFormError(Object.values(errors)[0][0])
      } else {
        setFormError(err.response?.data?.message || 'Failed to submit ticket.')
      }
    } finally {
      setSaving(false)
    }
  }

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-white">Helpdesk Tickets</h2>
          <p className="text-sm text-slate-400">Submit IT support requests and track resolution progress</p>
        </div>

        <button
          onClick={() => {
            setForm(EMPTY_FORM)
            setFormError('')
            setModalOpen(true)
          }}
          className="inline-flex items-center gap-2 px-4 py-2.5 rounded-lg bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-sm transition cursor-pointer"
        >
          <Plus className="w-4 h-4" />
          New Ticket
        </button>
      </div>

      {/* Search & Filters */}
      <div className="flex flex-col sm:flex-row gap-3">
        <div className="relative flex-1">
          <Search className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Search by ticket #, title, or description..."
            className="w-full pl-10 pr-4 py-2.5 rounded-lg bg-slate-900 border border-slate-800 text-sm text-white focus:outline-none focus:border-sky-500"
          />
        </div>

        <select
          value={statusFilter}
          onChange={(e) => setStatusFilter(e.target.value)}
          className="px-3.5 py-2.5 rounded-lg bg-slate-900 border border-slate-800 text-sm text-white"
        >
          <option value="">All Statuses</option>
          <option value="open">Open</option>
          <option value="in_progress">In Progress</option>
          <option value="resolved">Resolved</option>
          <option value="closed">Closed</option>
        </select>

        <select
          value={priorityFilter}
          onChange={(e) => setPriorityFilter(e.target.value)}
          className="px-3.5 py-2.5 rounded-lg bg-slate-900 border border-slate-800 text-sm text-white"
        >
          <option value="">All Priorities</option>
          <option value="low">Low</option>
          <option value="medium">Medium</option>
          <option value="high">High</option>
          <option value="urgent">Urgent</option>
        </select>
      </div>

      {/* Tickets Table */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-slate-400">
                <th className="px-4 py-3">Ticket #</th>
                <th className="px-4 py-3">Issue</th>
                <th className="px-4 py-3">Requester</th>
                <th className="px-4 py-3">Technician</th>
                <th className="px-4 py-3">Priority</th>
                <th className="px-4 py-3">Status</th>
                <th className="px-4 py-3 text-right">Replies</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {loading ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-slate-400">
                    Loading tickets...
                  </td>
                </tr>
              ) : tickets.length === 0 ? (
                <tr>
                  <td colSpan={7} className="px-4 py-8 text-center text-slate-400">
                    No tickets found.
                  </td>
                </tr>
              ) : (
                tickets.map((ticket) => (
                  <tr key={ticket.id} className="hover:bg-slate-800/40">
                    <td className="px-4 py-3.5 font-mono text-sky-400 font-medium">
                      <Link to={`/tickets/${ticket.id}`} className="hover:underline">
                        {ticket.ticket_number}
                      </Link>
                    </td>
                    <td className="px-4 py-3.5">
                      <Link
                        to={`/tickets/${ticket.id}`}
                        className="font-medium text-white hover:text-sky-400 transition"
                      >
                        {ticket.title}
                      </Link>
                      <p className="text-xs text-slate-400 mt-0.5">
                        {ticket.category}
                        {ticket.asset ? ` · ${ticket.asset.asset_tag} (${ticket.asset.name})` : ''}
                      </p>
                    </td>
                    <td className="px-4 py-3.5 text-slate-300">{ticket.requester?.name}</td>
                    <td className="px-4 py-3.5 text-slate-300">
                      {ticket.assignee ? ticket.assignee.name : <span className="text-slate-500">Unassigned</span>}
                    </td>
                    <td className="px-4 py-3.5">
                      <span
                        className={`px-2.5 py-1 text-xs font-medium capitalize rounded-full ${
                          PRIORITY_STYLES[ticket.priority]
                        }`}
                      >
                        {ticket.priority}
                      </span>
                    </td>
                    <td className="px-4 py-3.5">
                      <span
                        className={`px-2.5 py-1 text-xs font-medium rounded-full ${
                          STATUS_STYLES[ticket.status]
                        }`}
                      >
                        {formatLabel(ticket.status)}
                      </span>
                    </td>
                    <td className="px-4 py-3.5 text-right text-slate-400">
                      <span className="inline-flex items-center gap-1">
                        <MessageSquare className="w-3.5 h-3.5" />
                        {ticket.comments_count ?? 0}
                      </span>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* New Ticket Modal */}
      {modalOpen && (
        <div className="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4">
          <div className="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-lg p-6">
            <div className="flex items-center justify-between mb-4">
              <h3 className="text-lg font-bold text-white">Submit New Helpdesk Ticket</h3>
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
              <div>
                <label className="block text-xs text-slate-300 mb-1">Issue Title *</label>
                <input
                  name="title"
                  required
                  value={form.title}
                  onChange={handleChange}
                  placeholder="e.g., Cannot connect to office Wi-Fi"
                  className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                />
              </div>

              <div className="grid grid-cols-2 gap-4">
                <div>
                  <label className="block text-xs text-slate-300 mb-1">Category</label>
                  <select
                    name="category"
                    value={form.category}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  >
                    <option value="Hardware">Hardware</option>
                    <option value="Software">Software</option>
                    <option value="Network">Network</option>
                    <option value="Access">Access</option>
                    <option value="Other">Other</option>
                  </select>
                </div>

                <div>
                  <label className="block text-xs text-slate-300 mb-1">Priority</label>
                  <select
                    name="priority"
                    value={form.priority}
                    onChange={handleChange}
                    className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                  >
                    <option value="low">Low</option>
                    <option value="medium">Medium</option>
                    <option value="high">High</option>
                    <option value="urgent">Urgent</option>
                  </select>
                </div>
              </div>

              <div>
                <label className="block text-xs text-slate-300 mb-1">Related IT Asset (Optional)</label>
                <select
                  name="asset_id"
                  value={form.asset_id}
                  onChange={handleChange}
                  className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                >
                  <option value="">None / Not tied to specific equipment</option>
                  {assets.map((a) => (
                    <option key={a.id} value={a.id}>
                      {a.asset_tag} — {a.name}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="block text-xs text-slate-300 mb-1">Description *</label>
                <textarea
                  name="description"
                  required
                  rows={4}
                  value={form.description}
                  onChange={handleChange}
                  placeholder="Describe what happened and any error messages you saw..."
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
                  {saving ? 'Submitting...' : 'Submit Ticket'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}
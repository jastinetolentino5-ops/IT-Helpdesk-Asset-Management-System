import { useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { ArrowLeft, Send, Lock, Trash2 } from 'lucide-react'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'

export default function TicketDetailPage() {
  const { id } = useParams() // reads ":id" from the URL (/tickets/1)
  const navigate = useNavigate()
  const { user } = useAuth()
  const isStaff = user?.role === 'admin' || user?.role === 'technician'
  const isAdmin = user?.role === 'admin'

  const [ticket, setTicket] = useState(null)
  const [staffList, setStaffList] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  // Comment box state
  const [commentText, setCommentText] = useState('')
  const [isInternal, setIsInternal] = useState(false)
  const [posting, setPosting] = useState(false)

  const loadTicket = () => {
    api
      .get(`/tickets/${id}`)
      .then((res) => setTicket(res.data.data))
      .catch(() => setError('Could not load ticket (or you do not have permission).'))
      .finally(() => setLoading(false))
  }

  useEffect(() => {
    loadTicket()
    if (isStaff) {
      api.get('/users').then((res) => {
        const itUsers = res.data.data.filter((u) => u.role === 'admin' || u.role === 'technician')
        setStaffList(itUsers)
      })
    }
  }, [id])

  const handleUpdateField = async (field, value) => {
    try {
      const res = await api.put(`/tickets/${id}`, { [field]: value || null })
      setTicket((prev) => ({ ...prev, ...res.data.data }))
    } catch (err) {
      alert(err.response?.data?.message || 'Failed to update ticket.')
    }
  }

  const handlePostComment = async (e) => {
    e.preventDefault()
    if (!commentText.trim()) return
    setPosting(true)

    try {
      const res = await api.post(`/tickets/${id}/comments`, {
        comment: commentText,
        is_internal: isStaff ? isInternal : false,
      })
      setTicket((prev) => ({
        ...prev,
        comments: [...(prev.comments || []), res.data.data],
      }))
      setCommentText('')
      setIsInternal(false)
    } catch (err) {
      alert(err.response?.data?.message || 'Failed to add comment.')
    } finally {
      setPosting(false)
    }
  }

  const handleDelete = async () => {
    if (!window.confirm(`Delete ticket ${ticket.ticket_number}?`)) return
    await api.delete(`/tickets/${id}`)
    navigate('/tickets')
  }

  if (loading) return <p className="text-slate-400">Loading ticket details...</p>
  if (error || !ticket) return <p className="text-red-400">{error || 'Ticket not found.'}</p>

  return (
    <div className="space-y-6 max-w-5xl">
      <div className="flex items-center justify-between">
        <Link
          to="/tickets"
          className="inline-flex items-center gap-2 text-sm text-slate-400 hover:text-white"
        >
          <ArrowLeft className="w-4 h-4" />
          Back to Tickets
        </Link>

        {isAdmin && (
          <button
            onClick={handleDelete}
            className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 text-sm cursor-pointer"
          >
            <Trash2 className="w-4 h-4" />
            Delete Ticket
          </button>
        )}
      </div>

      {/* Ticket Header & Description */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-4">
        <div className="flex flex-wrap items-center gap-3">
          <span className="font-mono text-sm px-2.5 py-1 rounded bg-sky-500/15 text-sky-400 font-semibold">
            {ticket.ticket_number}
          </span>
          <span className="text-xs px-2.5 py-1 rounded bg-slate-800 text-slate-300">
            {ticket.category}
          </span>
          {ticket.asset && (
            <span className="text-xs px-2.5 py-1 rounded bg-emerald-500/15 text-emerald-400">
              Asset: {ticket.asset.asset_tag} ({ticket.asset.name})
            </span>
          )}
        </div>

        <h2 className="text-2xl font-bold text-white">{ticket.title}</h2>
        <p className="text-slate-300 whitespace-pre-line">{ticket.description}</p>

        <div className="pt-4 border-t border-slate-800 grid grid-cols-1 sm:grid-cols-4 gap-4 text-sm">
          <div>
            <p className="text-xs text-slate-400 mb-1">Requester</p>
            <p className="font-medium text-white">{ticket.requester?.name}</p>
            <p className="text-xs text-slate-500">{ticket.requester?.department || '—'}</p>
          </div>

          <div>
            <p className="text-xs text-slate-400 mb-1">Status</p>
            {isStaff ? (
              <select
                value={ticket.status}
                onChange={(e) => handleUpdateField('status', e.target.value)}
                className="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-white text-sm"
              >
                <option value="open">Open</option>
                <option value="in_progress">In Progress</option>
                <option value="resolved">Resolved</option>
                <option value="closed">Closed</option>
              </select>
            ) : (
              <p className="capitalize font-medium text-white">{ticket.status.replace('_', ' ')}</p>
            )}
          </div>

          <div>
            <p className="text-xs text-slate-400 mb-1">Priority</p>
            {isStaff ? (
              <select
                value={ticket.priority}
                onChange={(e) => handleUpdateField('priority', e.target.value)}
                className="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-white text-sm"
              >
                <option value="low">Low</option>
                <option value="medium">Medium</option>
                <option value="high">High</option>
                <option value="urgent">Urgent</option>
              </select>
            ) : (
              <p className="capitalize font-medium text-white">{ticket.priority}</p>
            )}
          </div>

          <div>
            <p className="text-xs text-slate-400 mb-1">Assigned Technician</p>
            {isStaff ? (
              <select
                value={ticket.assigned_to || ''}
                onChange={(e) =>
                  handleUpdateField('assigned_to', e.target.value ? Number(e.target.value) : null)
                }
                className="w-full px-2.5 py-1.5 rounded-lg bg-slate-800 border border-slate-700 text-white text-sm"
              >
                <option value="">Unassigned</option>
                {staffList.map((s) => (
                  <option key={s.id} value={s.id}>
                    {s.name}
                  </option>
                ))}
              </select>
            ) : (
              <p className="font-medium text-white">{ticket.assignee?.name || 'Unassigned'}</p>
            )}
          </div>
        </div>
      </div>

      {/* Comments / Conversation Section */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-5">
        <h3 className="font-semibold text-white">
          Activity & Comments ({ticket.comments?.length || 0})
        </h3>

        <div className="space-y-3">
          {ticket.comments?.length === 0 ? (
            <p className="text-sm text-slate-500">No comments yet. Post an update below!</p>
          ) : (
            ticket.comments.map((c) => (
              <div
                key={c.id}
                className={`p-4 rounded-xl border ${
                  c.is_internal
                    ? 'bg-amber-500/5 border-amber-500/30'
                    : 'bg-slate-800/60 border-slate-800'
                }`}
              >
                <div className="flex items-center justify-between gap-2 mb-1.5">
                  <div className="flex items-center gap-2">
                    <span className="text-sm font-semibold text-white">{c.user?.name}</span>
                    <span className="text-[11px] uppercase px-2 py-0.5 rounded-full bg-slate-800 text-slate-400">
                      {c.user?.role}
                    </span>
                    {c.is_internal && (
                      <span className="inline-flex items-center gap-1 text-[11px] px-2 py-0.5 rounded-full bg-amber-500/15 text-amber-400">
                        <Lock className="w-3 h-3" /> Internal IT Note
                      </span>
                    )}
                  </div>
                  <span className="text-xs text-slate-500">
                    {new Date(c.created_at).toLocaleString()}
                  </span>
                </div>
                <p className="text-sm text-slate-200 whitespace-pre-line">{c.comment}</p>
              </div>
            ))
          )}
        </div>

        {/* Add Comment Form */}
        <form onSubmit={handlePostComment} className="space-y-3 pt-3 border-t border-slate-800">
          <textarea
            rows={3}
            required
            value={commentText}
            onChange={(e) => setCommentText(e.target.value)}
            placeholder="Write a reply or troubleshooting update..."
            className="w-full px-3.5 py-2.5 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white focus:outline-none focus:border-sky-500"
          />

          <div className="flex items-center justify-between">
            {isStaff ? (
              <label className="inline-flex items-center gap-2 text-xs text-amber-400 cursor-pointer">
                <input
                  type="checkbox"
                  checked={isInternal}
                  onChange={(e) => setIsInternal(e.target.checked)}
                  className="rounded"
                />
                Mark as Internal IT Note (hidden from employee)
              </label>
            ) : (
              <span />
            )}

            <button
              type="submit"
              disabled={posting}
              className="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-sky-500 hover:bg-sky-400 disabled:opacity-50 text-slate-950 font-semibold text-sm cursor-pointer"
            >
              <Send className="w-4 h-4" />
              {posting ? 'Posting...' : 'Post Comment'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}
import { useCallback, useEffect, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import {
  ArrowLeft,
  Send,
  Lock,
  Trash2,
  Clock,
  AlertTriangle,
  CheckCircle2,
  RotateCcw,
  Paperclip,
  Download,
  History,
  MessageSquare,
} from 'lucide-react'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'

const SLA_STYLES = {
  on_track: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  met: 'bg-emerald-500/15 text-emerald-400 border-emerald-500/30',
  warning: 'bg-amber-500/15 text-amber-400 border-amber-500/30',
  breached: 'bg-red-500/15 text-red-400 border-red-500/30',
}

const SLA_LABELS = {
  on_track: 'SLA On Track',
  met: 'SLA Met',
  warning: 'SLA Warning (Near Deadline)',
  breached: 'SLA Breached / Overdue',
}

export default function TicketDetailPage() {
  const { id } = useParams()
  const navigate = useNavigate()
  const { user } = useAuth()
  const isStaff = user?.role === 'admin' || user?.role === 'technician'
  const isAdmin = user?.role === 'admin'

  const [ticket, setTicket] = useState(null)
  const [staffList, setStaffList] = useState([])
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [activeTab, setActiveTab] = useState('comments') // 'comments' | 'timeline'

  // Comment state
  const [commentText, setCommentText] = useState('')
  const [isInternal, setIsInternal] = useState(false)
  const [posting, setPosting] = useState(false)

  // File upload state
  const [uploading, setUploading] = useState(false)

  // Action modal state: null | 'resolve' | 'reopen' | 'escalate'
  const [actionModal, setActionModal] = useState(null)
  const [actionText, setActionText] = useState('')
  const [actionSubmitting, setActionSubmitting] = useState(false)
  const [actionError, setActionError] = useState('')

  const loadTicket = useCallback(() => {
    api
      .get(`/tickets/${id}`)
      .then((res) => setTicket(res.data.data))
      .catch(() => setError('Could not load ticket (or you do not have permission).'))
      .finally(() => setLoading(false))
  }, [id])

  useEffect(() => {
    loadTicket()
    if (isStaff) {
      api.get('/users').then((res) => {
        const itUsers = res.data.data.filter((u) => u.role === 'admin' || u.role === 'technician')
        setStaffList(itUsers)
      })
    }
  }, [isStaff, loadTicket])

  const handleUpdateField = async (field, value) => {
    try {
      const res = await api.put(`/tickets/${id}`, { [field]: value || null })
      setTicket(res.data.data)
    } catch (err) {
      alert(err.response?.data?.message || 'Failed to update ticket.')
    }
  }

  const handlePostComment = async (e) => {
    e.preventDefault()
    if (!commentText.trim()) return
    setPosting(true)
    try {
      await api.post(`/tickets/${id}/comments`, {
        comment: commentText,
        is_internal: isStaff ? isInternal : false,
      })
      setCommentText('')
      setIsInternal(false)
      loadTicket()
    } catch (err) {
      alert(err.response?.data?.message || 'Failed to add comment.')
    } finally {
      setPosting(false)
    }
  }

  const handleWorkflowSubmit = async (e) => {
    e.preventDefault()
    setActionError('')
    setActionSubmitting(true)

    try {
      let res
      if (actionModal === 'resolve') {
        res = await api.post(`/tickets/${id}/resolve`, { resolution_notes: actionText })
      } else if (actionModal === 'reopen') {
        res = await api.post(`/tickets/${id}/reopen`, { reason: actionText })
      } else if (actionModal === 'escalate') {
        res = await api.post(`/tickets/${id}/escalate`, { reason: actionText })
      }
      setTicket(res.data.data)
      setActionModal(null)
      setActionText('')
    } catch (err) {
      const errors = err.response?.data?.errors
      setActionError(errors ? Object.values(errors)[0][0] : err.response?.data?.message || 'Action failed.')
    } finally {
      setActionSubmitting(false)
    }
  }

  const handleFileUpload = async (e) => {
    const file = e.target.files?.[0]
    if (!file) return
    setUploading(true)

    const formData = new FormData()
    formData.append('file', file)

    try {
      await api.post(`/tickets/${id}/attachments`, formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      })
      loadTicket()
    } catch (err) {
      const errors = err.response?.data?.errors
      alert(errors ? Object.values(errors)[0][0] : err.response?.data?.message || 'Upload failed.')
    } finally {
      setUploading(false)
      e.target.value = ''
    }
  }

  // Secure authenticated download using Blob (sends Sanctum Bearer token!)
  const handleDownloadAttachment = async (att) => {
    try {
      const res = await api.get(`/tickets/${id}/attachments/${att.id}`, {
        responseType: 'blob',
      })
      const url = window.URL.createObjectURL(new Blob([res.data]))
      const link = document.createElement('a')
      link.href = url
      link.setAttribute('download', att.original_name)
      document.body.appendChild(link)
      link.click()
      link.remove()
      window.URL.revokeObjectURL(url)
    } catch {
      alert('Could not download file.')
    }
  }

  const handleDeleteAttachment = async (attId) => {
    if (!window.confirm('Remove this attachment?')) return
    await api.delete(`/tickets/${id}/attachments/${attId}`)
    loadTicket()
  }

  const handleDelete = async () => {
    if (!window.confirm(`Archive ticket ${ticket.ticket_number}?`)) return
    await api.delete(`/tickets/${id}`)
    navigate('/tickets')
  }

  if (loading) return <p className="text-slate-400">Loading ticket details...</p>
  if (error || !ticket) return <p className="text-red-400">{error || 'Ticket not found.'}</p>

  const isResolvedOrClosed = ticket.status === 'resolved' || ticket.status === 'closed'

  return (
    <div className="space-y-6 max-w-5xl">
      {/* Top Action Bar */}
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Link
          to="/tickets"
          className="inline-flex items-center gap-2 text-sm text-slate-400 hover:text-white"
        >
          <ArrowLeft className="w-4 h-4" />
          Back to Tickets
        </Link>

        <div className="flex flex-wrap items-center gap-2">
          {isStaff && !isResolvedOrClosed && (
            <>
              <button
                onClick={() => {
                  setActionModal('escalate')
                  setActionText('')
                  setActionError('')
                }}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-500/15 hover:bg-amber-500/25 text-amber-400 text-sm cursor-pointer"
              >
                <AlertTriangle className="w-4 h-4" />
                Escalate
              </button>
              <button
                onClick={() => {
                  setActionModal('resolve')
                  setActionText('')
                  setActionError('')
                }}
                className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-semibold text-sm cursor-pointer"
              >
                <CheckCircle2 className="w-4 h-4" />
                Resolve Ticket
              </button>
            </>
          )}

          {isResolvedOrClosed && (
            <button
              onClick={() => {
                setActionModal('reopen')
                setActionText('')
                setActionError('')
              }}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-sky-500/15 hover:bg-sky-500/25 text-sky-400 text-sm cursor-pointer"
            >
              <RotateCcw className="w-4 h-4" />
              Reopen Ticket
            </button>
          )}

          {isAdmin && (
            <button
              onClick={handleDelete}
              className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-red-500/10 hover:bg-red-500/20 text-red-400 text-sm cursor-pointer"
            >
              <Trash2 className="w-4 h-4" />
              Archive
            </button>
          )}
        </div>
      </div>

      {/* SLA & Escalation Status Banner */}
      {ticket.resolution_due_at && (
        <div
          className={`p-4 rounded-xl border flex flex-wrap items-center justify-between gap-3 text-sm ${
            SLA_STYLES[ticket.sla_status] || 'bg-slate-900 border-slate-800 text-slate-300'
          }`}
        >
          <div className="flex items-center gap-2 font-semibold">
            <Clock className="w-4 h-4" />
            {SLA_LABELS[ticket.sla_status] || 'SLA Active'}
            {ticket.is_escalated && (
              <span className="ml-2 px-2 py-0.5 text-xs rounded-full bg-red-500 text-white">
                ESCALATED
              </span>
            )}
          </div>
          <div className="text-xs opacity-90 flex flex-wrap gap-4">
            {ticket.response_due_at && (
              <span>Response Due: {new Date(ticket.response_due_at).toLocaleString()}</span>
            )}
            <span>Resolution Due: {new Date(ticket.resolution_due_at).toLocaleString()}</span>
          </div>
        </div>
      )}

      {/* Ticket Header & Metadata */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-4">
        <div className="flex flex-wrap items-center gap-2">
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
          {ticket.reopened_count > 0 && (
            <span className="text-xs px-2.5 py-1 rounded bg-amber-500/15 text-amber-400">
              Reopened {ticket.reopened_count}x
            </span>
          )}
        </div>

        <h2 className="text-2xl font-bold text-white">{ticket.title}</h2>
        <p className="text-slate-300 whitespace-pre-line">{ticket.description}</p>

        {ticket.escalation_reason && (
          <div className="p-3 rounded-lg bg-red-500/10 border border-red-500/30 text-sm text-red-300">
            <strong className="text-red-400">Escalation Reason:</strong> {ticket.escalation_reason}
          </div>
        )}

        {ticket.resolution_notes && (
          <div className="p-3 rounded-lg bg-emerald-500/10 border border-emerald-500/30 text-sm text-emerald-300">
            <strong className="text-emerald-400">Resolution Notes:</strong> {ticket.resolution_notes}
          </div>
        )}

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

      {/* Secure Attachments Card */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-5 space-y-3">
        <div className="flex items-center justify-between">
          <h3 className="font-semibold text-white text-sm flex items-center gap-2">
            <Paperclip className="w-4 h-4 text-sky-400" />
            Attachments ({ticket.attachments?.length || 0})
          </h3>
          <label className="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs text-sky-400 font-medium cursor-pointer">
            <Paperclip className="w-3.5 h-3.5" />
            {uploading ? 'Uploading...' : 'Attach File (max 5MB)'}
            <input type="file" onChange={handleFileUpload} disabled={uploading} className="hidden" />
          </label>
        </div>

        {ticket.attachments?.length > 0 ? (
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-2">
            {ticket.attachments.map((att) => (
              <div
                key={att.id}
                className="flex items-center justify-between p-3 rounded-lg bg-slate-800/60 border border-slate-800 text-sm"
              >
                <div className="min-w-0 pr-2">
                  <p className="text-white truncate font-medium">{att.original_name}</p>
                  <p className="text-xs text-slate-400">
                    {(att.size_bytes / 1024).toFixed(1)} KB · {att.user?.name}
                  </p>
                </div>
                <div className="flex items-center gap-1 shrink-0">
                  <button
                    onClick={() => handleDownloadAttachment(att)}
                    title="Download"
                    className="p-1.5 rounded text-sky-400 hover:bg-slate-700 cursor-pointer"
                  >
                    <Download className="w-4 h-4" />
                  </button>
                  {(isAdmin || att.user_id === user?.id) && (
                    <button
                      onClick={() => handleDeleteAttachment(att.id)}
                      title="Delete"
                      className="p-1.5 rounded text-slate-400 hover:text-red-400 hover:bg-slate-700 cursor-pointer"
                    >
                      <Trash2 className="w-4 h-4" />
                    </button>
                  )}
                </div>
              </div>
            ))}
          </div>
        ) : (
          <p className="text-xs text-slate-500">No files attached yet (screenshots, PDFs, or logs).</p>
        )}
      </div>

      {/* Tabs: Comments vs Activity Timeline */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-5">
        <div className="flex items-center gap-4 border-b border-slate-800 pb-3">
          <button
            onClick={() => setActiveTab('comments')}
            className={`inline-flex items-center gap-2 text-sm font-semibold pb-1 border-b-2 transition cursor-pointer ${
              activeTab === 'comments'
                ? 'border-sky-400 text-sky-400'
                : 'border-transparent text-slate-400 hover:text-white'
            }`}
          >
            <MessageSquare className="w-4 h-4" />
            Comments ({ticket.comments?.length || 0})
          </button>
          <button
            onClick={() => setActiveTab('timeline')}
            className={`inline-flex items-center gap-2 text-sm font-semibold pb-1 border-b-2 transition cursor-pointer ${
              activeTab === 'timeline'
                ? 'border-sky-400 text-sky-400'
                : 'border-transparent text-slate-400 hover:text-white'
            }`}
          >
            <History className="w-4 h-4" />
            Activity Timeline ({ticket.activities?.length || 0})
          </button>
        </div>

        {activeTab === 'comments' ? (
          <>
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
          </>
        ) : (
          <div className="space-y-3">
            {ticket.activities?.length === 0 ? (
              <p className="text-sm text-slate-500">No activity recorded yet.</p>
            ) : (
              ticket.activities.map((act) => (
                <div key={act.id} className="flex items-start gap-3 text-sm">
                  <div className="w-2 h-2 mt-2 rounded-full bg-sky-400 shrink-0" />
                  <div className="flex-1 bg-slate-800/40 border border-slate-800 rounded-lg p-3">
                    <p className="text-slate-200">{act.description}</p>
                    <p className="text-xs text-slate-500 mt-1">
                      {new Date(act.created_at).toLocaleString()}
                    </p>
                  </div>
                </div>
              ))
            )}
          </div>
        )}
      </div>

      {/* Workflow Action Modal (Resolve / Reopen / Escalate) */}
      {actionModal && (
        <div className="fixed inset-0 z-50 bg-black/70 flex items-center justify-center p-4">
          <div className="bg-slate-900 border border-slate-800 rounded-2xl w-full max-w-md p-6 space-y-4">
            <h3 className="text-lg font-bold text-white capitalize">
              {actionModal === 'resolve' && 'Resolve Ticket'}
              {actionModal === 'reopen' && 'Reopen Ticket'}
              {actionModal === 'escalate' && 'Escalate Ticket to URGENT'}
            </h3>

            {actionError && (
              <div className="p-3 rounded-lg bg-red-500/10 border border-red-500/30 text-red-400 text-sm">
                {actionError}
              </div>
            )}

            <form onSubmit={handleWorkflowSubmit} className="space-y-4">
              <div>
                <label className="block text-xs text-slate-300 mb-1">
                  {actionModal === 'resolve' ? 'Resolution Notes *' : 'Reason *'}
                </label>
                <textarea
                  required
                  minLength={5}
                  rows={4}
                  value={actionText}
                  onChange={(e) => setActionText(e.target.value)}
                  placeholder={
                    actionModal === 'resolve'
                      ? 'Describe how the issue was fixed...'
                      : 'Explain why this ticket is being ' + actionModal + 'd...'
                  }
                  className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                />
              </div>

              <div className="flex justify-end gap-3">
                <button
                  type="button"
                  onClick={() => setActionModal(null)}
                  className="px-4 py-2 rounded-lg bg-slate-800 text-sm text-slate-200 cursor-pointer"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  disabled={actionSubmitting}
                  className="px-4 py-2 rounded-lg bg-sky-500 hover:bg-sky-400 text-slate-950 font-semibold text-sm cursor-pointer"
                >
                  {actionSubmitting ? 'Submitting...' : 'Confirm'}
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  )
}
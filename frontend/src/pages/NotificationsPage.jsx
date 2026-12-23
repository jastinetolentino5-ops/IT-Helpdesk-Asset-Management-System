import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Bell, CheckCheck, Trash2, ExternalLink } from 'lucide-react'
import api from '../api/axios'

const SEVERITY_STYLES = {
  info: 'border-l-sky-400',
  success: 'border-l-emerald-400',
  warning: 'border-l-amber-400',
  danger: 'border-l-red-400',
}

export default function NotificationsPage() {
  const [items, setItems] = useState([])
  const [unreadCount, setUnreadCount] = useState(0)
  const [unreadOnly, setUnreadOnly] = useState(false)
  const [loading, setLoading] = useState(true)

  const fetchNotifications = useCallback(async () => {
    setLoading(true)
    try {
      const res = await api.get('/notifications', {
        params: unreadOnly ? { unread_only: 1 } : {},
      })
      setItems(res.data.data)
      setUnreadCount(res.data.unread_count)
    } finally {
      setLoading(false)
    }
  }, [unreadOnly])

  useEffect(() => {
    fetchNotifications()
  }, [fetchNotifications])

  const handleToggleRead = async (n) => {
    await api.put(`/notifications/${n.id}/read`, { unread: Boolean(n.read_at) })
    fetchNotifications()
  }

  const handleMarkAllRead = async () => {
    await api.post('/notifications/read-all')
    fetchNotifications()
  }

  const handleDelete = async (id) => {
    await api.delete(`/notifications/${id}`)
    fetchNotifications()
  }

  return (
    <div className="space-y-6 max-w-4xl">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h2 className="text-2xl font-bold text-white flex items-center gap-2">
            <Bell className="w-6 h-6 text-sky-400" />
            Notifications
            {unreadCount > 0 && (
              <span className="text-xs px-2.5 py-0.5 rounded-full bg-sky-500/20 text-sky-400">
                {unreadCount} unread
              </span>
            )}
          </h2>
          <p className="text-sm text-slate-400">
            Stay updated on ticket assignments, replies, SLA alerts, and asset events
          </p>
        </div>

        <div className="flex items-center gap-3">
          <label className="inline-flex items-center gap-2 text-sm text-slate-300 cursor-pointer">
            <input
              type="checkbox"
              checked={unreadOnly}
              onChange={(e) => setUnreadOnly(e.target.checked)}
            />
            Unread only
          </label>

          {unreadCount > 0 && (
            <button
              onClick={handleMarkAllRead}
              className="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-slate-800 hover:bg-slate-700 text-sm text-sky-400 cursor-pointer"
            >
              <CheckCheck className="w-4 h-4" />
              Mark all read
            </button>
          )}
        </div>
      </div>

      <div className="space-y-3">
        {loading ? (
          <p className="text-slate-400 text-sm">Loading notifications...</p>
        ) : items.length === 0 ? (
          <div className="bg-slate-900 border border-slate-800 rounded-xl p-10 text-center text-slate-400">
            You&apos;re all caught up — no notifications to display!
          </div>
        ) : (
          items.map((n) => (
            <div
              key={n.id}
              className={`bg-slate-900 border border-slate-800 border-l-4 ${
                SEVERITY_STYLES[n.severity] || 'border-l-sky-400'
              } rounded-xl p-4 flex items-start justify-between gap-4 ${
                !n.read_at ? 'bg-slate-900' : 'opacity-70'
              }`}
            >
              <div className="space-y-1">
                <div className="flex items-center gap-2">
                  {!n.read_at && <span className="w-2 h-2 rounded-full bg-sky-400" />}
                  <h3 className="font-semibold text-white text-sm">{n.title}</h3>
                  <span className="text-xs text-slate-500">
                    {new Date(n.created_at).toLocaleString()}
                  </span>
                </div>
                <p className="text-sm text-slate-300">{n.message}</p>
                {n.link && (
                  <Link
                    to={n.link}
                    onClick={() => !n.read_at && api.put(`/notifications/${n.id}/read`)}
                    className="inline-flex items-center gap-1 text-xs text-sky-400 hover:underline pt-1"
                  >
                    Open item <ExternalLink className="w-3 h-3" />
                  </Link>
                )}
              </div>

              <div className="flex items-center gap-2 shrink-0">
                <button
                  onClick={() => handleToggleRead(n)}
                  className="text-xs px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-700 text-slate-300 cursor-pointer"
                >
                  {n.read_at ? 'Mark unread' : 'Mark read'}
                </button>
                <button
                  onClick={() => handleDelete(n.id)}
                  title="Delete"
                  className="p-1.5 rounded text-slate-400 hover:text-red-400 hover:bg-slate-800 cursor-pointer"
                >
                  <Trash2 className="w-4 h-4" />
                </button>
              </div>
            </div>
          ))
        )}
      </div>
    </div>
  )
}
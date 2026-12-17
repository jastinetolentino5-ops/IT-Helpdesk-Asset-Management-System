import { useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { Laptop, Ticket, Wrench, CheckCircle2 } from 'lucide-react'
import {
  ResponsiveContainer,
  BarChart,
  Bar,
  XAxis,
  YAxis,
  CartesianGrid,
  Tooltip,
  PieChart,
  Pie,
  Cell,
  Legend,
} from 'recharts'
import api from '../api/axios'

const PIE_COLORS = ['#38bdf8', '#34d399', '#fbbf24', '#f87171', '#a78bfa']

// Helper: converts "in_progress" -> "In Progress"
const formatLabel = (text) =>
  text ? text.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()) : ''

export default function DashboardPage() {
  const [data, setData] = useState(null)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  useEffect(() => {
    api
      .get('/dashboard')
      .then((res) => setData(res.data))
      .catch(() => setError('Failed to load dashboard data.'))
      .finally(() => setLoading(false))
  }, [])

  if (loading) {
    return <p className="text-slate-400">Loading dashboard analytics...</p>
  }

  if (error) {
    return <p className="text-red-400">{error}</p>
  }

  const { summary, tickets_by_status, assets_by_category, recent_tickets } = data

  const ticketChartData = tickets_by_status.map((item) => ({
    name: formatLabel(item.name),
    value: Number(item.value),
  }))

  const assetChartData = assets_by_category.map((item) => ({
    name: item.name,
    value: Number(item.value),
  }))

  const statCards = [
    {
      label: 'Total Assets',
      value: summary.total_assets,
      sub: `${summary.available_assets} available · ${summary.assigned_assets} assigned`,
      icon: Laptop,
      color: 'text-sky-400 bg-sky-500/10',
    },
    {
      label: 'Assets In Repair',
      value: summary.in_repair_assets,
      sub: 'Equipment currently under maintenance',
      icon: Wrench,
      color: 'text-amber-400 bg-amber-500/10',
    },
    {
      label: 'Active Tickets',
      value: summary.open_tickets + summary.in_progress_tickets,
      sub: `${summary.open_tickets} open · ${summary.in_progress_tickets} in progress`,
      icon: Ticket,
      color: 'text-rose-400 bg-rose-500/10',
    },
    {
      label: 'Resolved Tickets',
      value: summary.resolved_tickets,
      sub: `Out of ${summary.total_tickets} total tickets`,
      icon: CheckCircle2,
      color: 'text-emerald-400 bg-emerald-500/10',
    },
  ]

  return (
    <div className="space-y-6">
      <div>
        <h2 className="text-2xl font-bold text-white">Dashboard Overview</h2>
        <p className="text-sm text-slate-400">Live IT asset inventory & helpdesk ticket summary</p>
      </div>

      {/* 4 KPI Stat Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
        {statCards.map(({ label, value, sub, icon: Icon, color }) => (
          <div
            key={label}
            className="bg-slate-900 border border-slate-800 rounded-xl p-5 flex items-start justify-between"
          >
            <div>
              <p className="text-sm text-slate-400">{label}</p>
              <p className="text-3xl font-bold text-white mt-1">{value}</p>
              <p className="text-xs text-slate-500 mt-1">{sub}</p>
            </div>
            <div className={`p-2.5 rounded-lg ${color}`}>
              <Icon className="w-5 h-5" />
            </div>
          </div>
        ))}
      </div>

      {/* 2 Recharts Analytics Charts */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Bar Chart: Tickets by Status */}
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
          <h3 className="font-semibold text-white mb-4">Tickets by Status</h3>
          <div className="h-64">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={ticketChartData}>
                <CartesianGrid strokeDasharray="3 3" stroke="#1e293b" />
                <XAxis dataKey="name" stroke="#94a3b8" fontSize={12} />
                <YAxis allowDecimals={false} stroke="#94a3b8" fontSize={12} />
                <Tooltip
                  contentStyle={{
                    backgroundColor: '#0f172a',
                    border: '1px solid #334155',
                    borderRadius: '8px',
                  }}
                />
                <Bar dataKey="value" name="Tickets" fill="#38bdf8" radius={[6, 6, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </div>

        {/* Pie Chart: Assets by Category */}
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
          <h3 className="font-semibold text-white mb-4">Assets by Category</h3>
          <div className="h-64">
            <ResponsiveContainer width="100%" height="100%">
              <PieChart>
                <Pie
                  data={assetChartData}
                  dataKey="value"
                  nameKey="name"
                  cx="50%"
                  cy="50%"
                  outerRadius={80}
                  label
                >
                  {assetChartData.map((entry, idx) => (
                    <Cell key={entry.name} fill={PIE_COLORS[idx % PIE_COLORS.length]} />
                  ))}
                </Pie>
                <Tooltip
                  contentStyle={{
                    backgroundColor: '#0f172a',
                    border: '1px solid #334155',
                    borderRadius: '8px',
                  }}
                />
                <Legend />
              </PieChart>
            </ResponsiveContainer>
          </div>
        </div>
      </div>

      {/* Recent Tickets Table */}
      <div className="bg-slate-900 border border-slate-800 rounded-xl p-5">
        <div className="flex items-center justify-between mb-4">
          <h3 className="font-semibold text-white">Recent Helpdesk Tickets</h3>
          <Link to="/tickets" className="text-sm text-sky-400 hover:underline">
            View all →
          </Link>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-sm">
            <thead>
              <tr className="border-b border-slate-800 text-slate-400">
                <th className="py-2.5 pr-4">Ticket #</th>
                <th className="py-2.5 pr-4">Title</th>
                <th className="py-2.5 pr-4">Requester</th>
                <th className="py-2.5 pr-4">Priority</th>
                <th className="py-2.5">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-800/70">
              {recent_tickets.map((t) => (
                <tr key={t.id} className="hover:bg-slate-800/40">
                  <td className="py-3 pr-4 font-mono text-sky-400">{t.ticket_number}</td>
                  <td className="py-3 pr-4 font-medium text-white">{t.title}</td>
                  <td className="py-3 pr-4 text-slate-300">{t.requester?.name}</td>
                  <td className="py-3 pr-4 capitalize text-slate-300">{t.priority}</td>
                  <td className="py-3">
                    <span className="px-2.5 py-1 text-xs rounded-full bg-slate-800 text-slate-200">
                      {formatLabel(t.status)}
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  )
}
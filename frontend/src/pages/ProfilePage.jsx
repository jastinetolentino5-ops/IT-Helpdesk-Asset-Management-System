import { useState } from 'react'
import { UserCircle2, KeyRound, CheckCircle2 } from 'lucide-react'
import api from '../api/axios'
import { useAuth } from '../context/AuthContext'

export default function ProfilePage() {
  const { user, setUser } = useAuth()

  // Profile form
  const [profile, setProfile] = useState({
    name: user?.name || '',
    department: user?.department || '',
    phone: user?.phone || '',
    job_title: user?.job_title || '',
  })
  const [profileMsg, setProfileMsg] = useState({ type: '', text: '' })
  const [savingProfile, setSavingProfile] = useState(false)

  // Password form
  const [pw, setPw] = useState({
    current_password: '',
    password: '',
    password_confirmation: '',
  })
  const [pwMsg, setPwMsg] = useState({ type: '', text: '' })
  const [savingPw, setSavingPw] = useState(false)

  const handleSaveProfile = async (e) => {
    e.preventDefault()
    setProfileMsg({ type: '', text: '' })
    setSavingProfile(true)
    try {
      const res = await api.put('/profile', profile)
      setUser(res.data.user)
      setProfileMsg({ type: 'success', text: 'Profile updated successfully.' })
    } catch (err) {
      setProfileMsg({
        type: 'error',
        text: err.response?.data?.message || 'Could not update profile.',
      })
    } finally {
      setSavingProfile(false)
    }
  }

  const handleSavePassword = async (e) => {
    e.preventDefault()
    setPwMsg({ type: '', text: '' })
    setSavingPw(true)
    try {
      await api.put('/profile/password', pw)
      setPw({ current_password: '', password: '', password_confirmation: '' })
      setPwMsg({
        type: 'success',
        text: 'Password changed! All other logged-in devices were signed out.',
      })
    } catch (err) {
      const errors = err.response?.data?.errors
      setPwMsg({
        type: 'error',
        text: errors ? Object.values(errors)[0][0] : err.response?.data?.message || 'Failed to update password.',
      })
    } finally {
      setSavingPw(false)
    }
  }

  return (
    <div className="space-y-6 max-w-4xl">
      <div>
        <h2 className="text-2xl font-bold text-white">My Profile & Security</h2>
        <p className="text-sm text-slate-400">
          Update your contact information or change your account password
        </p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Profile Info Card */}
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-4">
          <div className="flex items-center gap-2 text-white font-semibold">
            <UserCircle2 className="w-5 h-5 text-sky-400" />
            Account Information
          </div>

          {profileMsg.text && (
            <div
              className={`p-3 rounded-lg text-sm flex items-center gap-2 ${
                profileMsg.type === 'success'
                  ? 'bg-emerald-500/10 border border-emerald-500/30 text-emerald-400'
                  : 'bg-red-500/10 border border-red-500/30 text-red-400'
              }`}
            >
              {profileMsg.type === 'success' && <CheckCircle2 className="w-4 h-4 shrink-0" />}
              {profileMsg.text}
            </div>
          )}

          <form onSubmit={handleSaveProfile} className="space-y-4">
            <div>
              <label className="block text-xs text-slate-400 mb-1">Email (read-only)</label>
              <input
                disabled
                value={user?.email || ''}
                className="w-full px-3 py-2 rounded-lg bg-slate-950 border border-slate-800 text-sm text-slate-500"
              />
            </div>

            <div>
              <label className="block text-xs text-slate-300 mb-1">Full Name *</label>
              <input
                required
                value={profile.name}
                onChange={(e) => setProfile({ ...profile, name: e.target.value })}
                className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
              />
            </div>

            <div>
              <label className="block text-xs text-slate-300 mb-1">Department</label>
              <input
                value={profile.department}
                onChange={(e) => setProfile({ ...profile, department: e.target.value })}
                placeholder="IT Support, Finance, HR..."
                className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
              />
            </div>

            <div className="grid grid-cols-2 gap-3">
              <div>
                <label className="block text-xs text-slate-300 mb-1">Job Title</label>
                <input
                  value={profile.job_title}
                  onChange={(e) => setProfile({ ...profile, job_title: e.target.value })}
                  placeholder="Systems Analyst"
                  className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                />
              </div>
              <div>
                <label className="block text-xs text-slate-300 mb-1">Phone</label>
                <input
                  value={profile.phone}
                  onChange={(e) => setProfile({ ...profile, phone: e.target.value })}
                  placeholder="0917-xxx-xxxx"
                  className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
                />
              </div>
            </div>

            <button
              type="submit"
              disabled={savingProfile}
              className="px-4 py-2 rounded-lg bg-sky-500 hover:bg-sky-400 disabled:opacity-50 text-sm font-semibold text-slate-950 cursor-pointer"
            >
              {savingProfile ? 'Saving...' : 'Save Profile'}
            </button>
          </form>
        </div>

        {/* Password Change Card */}
        <div className="bg-slate-900 border border-slate-800 rounded-xl p-6 space-y-4">
          <div className="flex items-center gap-2 text-white font-semibold">
            <KeyRound className="w-5 h-5 text-amber-400" />
            Change Password
          </div>

          {pwMsg.text && (
            <div
              className={`p-3 rounded-lg text-sm flex items-center gap-2 ${
                pwMsg.type === 'success'
                  ? 'bg-emerald-500/10 border border-emerald-500/30 text-emerald-400'
                  : 'bg-red-500/10 border border-red-500/30 text-red-400'
              }`}
            >
              {pwMsg.type === 'success' && <CheckCircle2 className="w-4 h-4 shrink-0" />}
              {pwMsg.text}
            </div>
          )}

          <form onSubmit={handleSavePassword} className="space-y-4">
            <div>
              <label className="block text-xs text-slate-300 mb-1">Current Password *</label>
              <input
                type="password"
                required
                value={pw.current_password}
                onChange={(e) => setPw({ ...pw, current_password: e.target.value })}
                className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
              />
            </div>

            <div>
              <label className="block text-xs text-slate-300 mb-1">New Password (min 8 chars) *</label>
              <input
                type="password"
                required
                minLength={8}
                value={pw.password}
                onChange={(e) => setPw({ ...pw, password: e.target.value })}
                className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
              />
            </div>

            <div>
              <label className="block text-xs text-slate-300 mb-1">Confirm New Password *</label>
              <input
                type="password"
                required
                value={pw.password_confirmation}
                onChange={(e) => setPw({ ...pw, password_confirmation: e.target.value })}
                className="w-full px-3 py-2 rounded-lg bg-slate-800 border border-slate-700 text-sm text-white"
              />
            </div>

            <button
              type="submit"
              disabled={savingPw}
              className="px-4 py-2 rounded-lg bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-sm font-semibold text-slate-950 cursor-pointer"
            >
              {savingPw ? 'Updating...' : 'Update Password'}
            </button>
          </form>
        </div>
      </div>
    </div>
  )
}
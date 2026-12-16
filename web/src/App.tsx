import { useState } from 'react'
import ImportUpload from './features/imports/ImportUpload'
import type { ImportUploadResponse } from './services/importService'
import ImportPreview from './features/imports/ImportPreview'
import './App.css'

function App() {
  const [latestImport, setLatestImport] =
    useState<ImportUploadResponse | null>(null)
  return (
    <div className="app-layout">
      <aside className="sidebar">
        <div className="brand">
          <div className="brand-icon">ES</div>
          <span>Enrolment Sync</span>
        </div>

        <nav className="sidebar-nav">
          <p className="nav-label">WORKSPACE</p>
          <a className="nav-item active" href="#dashboard">
            <span>▦</span> Dashboard
          </a>
          <a className="nav-item" href="#imports">
            <span>⇧</span> Imports
          </a>
        </nav>

        <div className="sidebar-footer">
          <span className="status-dot" />
          System connected
        </div>
      </aside>

      <main className="main-content">
        <header className="topbar">
          <div>
            <p className="breadcrumb">Workspace / Dashboard</p>
            <h1>Enrolment Dashboard</h1>
          </div>
          <div className="user-avatar">A</div>
        </header>

        <section className="page-intro">
          <div>
            <h2>Manage enrolment data</h2>
            <p>
              Upload, validate, review, and synchronize your SIS enrolment
              records.
            </p>
          </div>
        </section>

        <section className="stats-grid">
          <div className="stat-card">
            <p>Total Imports</p>
            <h3>—</h3>
            <span>Import batches processed</span>
          </div>

          <div className="stat-card">
            <p>Pending Review</p>
            <h3>—</h3>
            <span>Awaiting application</span>
          </div>

          <div className="stat-card">
            <p>Last Import</p>
            <h3>—</h3>
            <span>Most recent activity</span>
          </div>
        </section>

        <section className="content-card" id="imports">
          <div className="section-heading">
            <div>
              <h2>New enrolment import</h2>
              <p>Upload a CSV file to start the synchronization process.</p>
            </div>
            <span className="step-indicator">STEP 01 / 03</span>
          </div>

          <ImportUpload onUploaded={setLatestImport} />
        </section>

        {latestImport && (
          <section className="content-card">
            <div className="section-heading">
              <div>
                <h2>Preview generated successfully</h2>
                <p>{latestImport.filename}</p>
              </div>
              <span className="step-indicator">
                {latestImport.status.toUpperCase()}
              </span>
            </div>

            <p className="import-result">
              Import batch ID: <strong>{latestImport.batch_id}</strong>
            </p>
            <ImportPreview batchId={latestImport.batch_id} />
          </section>
        )}

        <section className="content-card">
          <div className="section-heading">
            <div>
              <h2>Recent imports</h2>
              <p>Review your previous enrolment synchronization batches.</p>
            </div>
            <button className="secondary-button" disabled>
              View all
            </button>
          </div>

          <div className="empty-state">
            <div className="empty-icon">▤</div>
            <h3>No recent imports</h3>
            <p>Your import activity will appear here.</p>
          </div>
        </section>

        <footer className="page-footer">
          Enrolment Sync · SIS Synchronization Tool
        </footer>
      </main>
    </div>
  )
}

export default App

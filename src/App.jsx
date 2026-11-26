import { useEffect, useState } from "react";
import "./App.css";
import { getApplications, getDashboard } from "./api";

const roles = [
  {
    id: "applicant",
    label: "Applicant",
    short: "AO",
    title: "Applicant workspace",
    subtitle: "Track your business permit from submission to release.",
  },
  {
    id: "admin",
    label: "Administrator",
    short: "SA",
    title: "Operations overview",
    subtitle: "Keep every application moving across the permitting office.",
  },
  {
    id: "assessor",
    label: "Assessor",
    short: "PA",
    title: "Assessment queue",
    subtitle: "Review requirements and compute fees with confidence.",
  },
  {
    id: "inspector",
    label: "Inspector",
    short: "BI",
    title: "Field inspection",
    subtitle: "Turn site visits into clear, auditable decisions.",
  },
  {
    id: "gis",
    label: "GIS mapping",
    short: "GIS",
    title: "Infrastructure intelligence",
    subtitle: "See businesses, roads, utilities, and risk areas in one map.",
  },
  {
    id: "super",
    label: "Super admin",
    short: "SU",
    title: "System command center",
    subtitle: "Manage users, permissions, integrations, and audit trails.",
  },
];

const navItems = [
  "Overview",
  "Applications",
  "Business registry",
  "Infrastructure map",
  "Reports",
];

function Brand({ compact = false }) {
  return (
    <div className={`brand ${compact ? "brand--compact" : ""}`}>
      <span className="brand-mark">
        <i></i>
        <i></i>
        <i></i>
      </span>
      <span>
        <strong>BIZEASE</strong>
        <small>ISABELA</small>
      </span>
    </div>
  );
}

function MiniIcon({ children }) {
  return (
    <span className="mini-icon" aria-hidden="true">
      {children}
    </span>
  );
}

function Status({ children, tone = "teal" }) {
  return (
    <span className={`status status--${tone}`}>
      <b></b>
      {children}
    </span>
  );
}

function Sidebar({ active = "Overview", role = "Business Owner" }) {
  return (
    <aside className="sidebar">
      <Brand compact />
      <div className="side-role">
        <span className="avatar avatar--small">
          {role === "Super Admin"
            ? "SU"
            : role === "Business Owner"
              ? "AO"
              : role.slice(0, 2).toUpperCase()}
        </span>
        <span>
          <b>{role}</b>
          <small>Isabela, Negros Occidental</small>
        </span>
      </div>
      <div className="side-label">Workspace</div>
      <nav>
        {navItems.map((item, index) => (
          <div
            className={`nav-item ${active === item ? "is-active" : ""}`}
            key={item}
          >
            <MiniIcon>{["+", "#", "B", "M", "R"][index]}</MiniIcon>
            <span>{item}</span>
            {item === "Applications" && <em>12</em>}
          </div>
        ))}
      </nav>
      <div className="side-label side-label--lower">System</div>
      <div className="nav-item">
        <MiniIcon>?</MiniIcon>
        <span>Help center</span>
      </div>
      <div className="nav-item">
        <MiniIcon>O</MiniIcon>
        <span>Settings</span>
      </div>
      <div className="side-footer">
        <span className="avatar">JD</span>
        <span>
          <b>Juan Dela Cruz</b>
          <small>Account settings</small>
        </span>
        <span className="dots">...</span>
      </div>
    </aside>
  );
}

function Topbar({ title = "Dashboard", eyebrow = "Monday, 18 November 2024" }) {
  return (
    <header className="topbar">
      <div>
        <span className="eyebrow">{eyebrow}</span>
        <h3>{title}</h3>
      </div>
      <div className="top-actions">
        <button className="icon-button" aria-label="Search">
          /
        </button>
        <button className="icon-button has-dot" aria-label="Notifications">
          !
        </button>
        <span className="top-divider"></span>
        <span className="avatar">JD</span>
      </div>
    </header>
  );
}

function Stat({ label, value, note, accent = "blue" }) {
  return (
    <div className="stat">
      <div className={`stat-icon stat-icon--${accent}`}>
        {accent === "amber"
          ? "!"
          : accent === "teal"
            ? "+"
            : accent === "navy"
              ? "B"
              : "A"}
      </div>
      <div>
        <span>{label}</span>
        <strong>{value}</strong>
        <small className={note.startsWith("+") ? "up" : ""}>{note}</small>
      </div>
    </div>
  );
}

function Bars({
  values = [35, 55, 42, 72, 60, 86, 74],
  labels = ["M", "T", "W", "T", "F", "S", "S"],
}) {
  return (
    <div className="bars">
      {values.map((value, index) => (
        <div className="bar-wrap" key={`${value}-${index}`}>
          <div className="bar" style={{ height: `${value}%` }}></div>
          <small>{labels[index]}</small>
        </div>
      ))}
    </div>
  );
}

function ApplicationTable({ assessor = false, applications = [] }) {
  const rows = assessor
    ? [
        [
          "BP-2024-0184",
          "Bayanihan Cafe",
          "Food service",
          "18 Nov 2024",
          "For review",
          "amber",
        ],
        [
          "BP-2024-0181",
          "Hinigaran Hardware",
          "Retail",
          "18 Nov 2024",
          "Complete",
          "teal",
        ],
        [
          "BP-2024-0177",
          "Bacolod Medical Pharmacy",
          "Health",
          "17 Nov 2024",
          "For review",
          "amber",
        ],
        [
          "BP-2024-0172",
          "Negros Agri Supply",
          "Wholesale",
          "15 Nov 2024",
          "Approved",
          "blue",
        ],
      ]
    : [
        [
          "BP-2024-0184",
          "Bayanihan Cafe",
          "New application",
          "18 Nov 2024",
          "In assessment",
          "amber",
        ],
        [
          "BP-2024-0179",
          "Kabuhi Kitchen",
          "Renewal",
          "17 Nov 2024",
          "Inspection scheduled",
          "teal",
        ],
        [
          "BP-2024-0172",
          "Negros Agri Supply",
          "Renewal",
          "15 Nov 2024",
          "Approved",
          "blue",
        ],
      ];
  const displayRows = applications.length
    ? applications.map((application) => [
        application.permit_code,
        application.business_name,
        application.application_type,
        application.submitted_at,
        application.status,
        application.status === "Approved"
          ? "blue"
          : application.status === "Complete" ||
              application.status === "Inspection scheduled"
            ? "teal"
            : "amber",
      ])
    : rows;
  return (
    <div className="table">
      <div className="table-head">
        <span>Permit ID</span>
        <span>Business name</span>
        <span>Type</span>
        <span>Submitted</span>
        <span>Status</span>
      </div>
      {displayRows.map((row) => (
        <div className="table-row" key={row[0]}>
          <b>{row[0]}</b>
          <span>{row[1]}</span>
          <span>{row[2]}</span>
          <span>{row[3]}</span>
          <Status tone={row[5]}>{row[4]}</Status>
        </div>
      ))}
    </div>
  );
}

function InspectorTable() {
  const rows = [
    ["INSP-2026-041", "Bayanihan Cafe", "Poblacion", "09:00 AM", "Scheduled", "amber"],
    ["INSP-2026-042", "Hinigaran Hardware", "Barangay 3", "10:30 AM", "Pending", "blue"],
    ["INSP-2026-043", "Kabuhi Kitchen", "Poblacion", "01:30 PM", "Ready", "teal"],
  ];
  return <div className="table"><div className="table-head"><span>Inspection ID</span><span>Business</span><span>Area</span><span>Schedule</span><span>Status</span></div>{rows.map((row) => <div className="table-row" key={row[0]}><b>{row[0]}</b><span>{row[1]}</span><span>{row[2]}</span><span>{row[3]}</span><Status tone={row[5]}>{row[4]}</Status></div>)}</div>;
}

function InfrastructureTable({ points = [] }) {
  const fallback = [["business", "Bayanihan Cafe", "Poblacion", "Active"], ["road", "National Highway, Isabela", "Municipal route", "Tracked"], ["utility", "Poblacion power line", "Barangay 2", "Active"], ["issue", "Barangay 4 drainage maintenance area", "Barangay 4", "Open"]];
  const rows = points.length ? points.map((point) => [point.point_type, point.label, `${Number(point.latitude).toFixed(4)}, ${Number(point.longitude).toFixed(4)}`, point.status]) : fallback;
  return <div className="table"><div className="table-head"><span>Layer</span><span>Asset</span><span>Coordinates / area</span><span>Status</span></div>{rows.map((row, index) => <div className="table-row infrastructure-row" key={`${row[0]}-${row[1]}-${index}`}><b>{row[0].toUpperCase()}</b><span>{row[1]}</span><span>{row[2]}</span><Status tone={row[3] === "open" ? "amber" : row[3] === "tracked" ? "blue" : "teal"}>{row[3]}</Status></div>)}</div>;
}

function UserTable() {
  const rows = [["USR-004", "Alex Reyes", "Administrator", "Active"], ["USR-005", "Maria Santos", "Assessor", "Active"], ["USR-006", "Juan Dela Cruz", "Applicant", "Active"]];
  return <div className="table"><div className="table-head"><span>User ID</span><span>Name</span><span>Role</span><span>Status</span></div>{rows.map((row) => <div className="table-row" key={row[0]}><b>{row[0]}</b><span>{row[1]}</span><span>{row[2]}</span><Status>{row[3]}</Status></div>)}</div>;
}

function DashboardScreen({ role, data }) {
  const config = roles.find((item) => item.id === role) || roles[0];
  const isApplicant = role === "applicant";
  const isAssessor = role === "assessor";
  const isInspector = role === "inspector";
  const isGis = role === "gis";
  const isSuper = role === "super";
  return (
    <div className={`dashboard-screen dashboard-screen--${role}`}>
      <Sidebar
        active={
          isGis
            ? "Infrastructure map"
            : isApplicant
              ? "Overview"
              : isAssessor || isInspector
                ? "Applications"
                : "Overview"
        }
        role={
          isApplicant
            ? "Business Owner"
            : isSuper
              ? "Super Admin"
              : config.label
        }
      />
      <main className="screen-main">
        <Topbar
          title={config.title}
          eyebrow={
            isGis ? "Live spatial operations" : "Monday, 18 November 2024"
          }
        />
        <div className="screen-content">
          <div className="welcome">
            <div>
              <span className="eyebrow">
                {isApplicant
                  ? "Good morning, Juan"
                  : `BIZEASE / ${config.short}`}
              </span>
              <h2>{config.title}</h2>
              <p>{config.subtitle}</p>
            </div>
            {isApplicant && (
              <button className="primary-button">+ New application</button>
            )}
            {isInspector && (
              <button className="primary-button">+ Log inspection</button>
            )}
          </div>
          {isGis ? (
            <GISPanel data={data} />
          ) : isSuper ? (
            <SuperPanel />
          ) : (
            <>
              <div className="stats-grid">
                <Stat
                  label={
                    isApplicant
                      ? "Active applications"
                      : isAssessor
                        ? "Pending assessment"
                        : isInspector
                          ? "Inspections today"
                          : "Total applications"
                  }
                  value={
                    data?.stats?.total ??
                    (isApplicant
                      ? "03"
                      : isAssessor
                        ? "18"
                        : isInspector
                          ? "08"
                          : "248")
                  }
                  note={
                    isApplicant ? "+1 this month" : "+12.4% from last month"
                  }
                  accent="blue"
                />
                <Stat
                  label={
                    isApplicant ? "Approved permits" : "Approved this month"
                  }
                  value={
                    data?.stats?.approved ??
                    (isApplicant
                      ? "09"
                      : isAssessor
                        ? "142"
                        : isInspector
                          ? "36"
                          : "184")
                  }
                  note="+8.2% from last month"
                  accent="teal"
                />
                <Stat
                  label={
                    isApplicant ? "Estimated fees" : "Avg. processing time"
                  }
                  value={
                    isApplicant
                      ? `P ${(data?.stats?.fees ?? 4850).toLocaleString()}`
                      : isInspector
                        ? "2.4 hrs"
                        : "3.8 days"
                  }
                  note={
                    isApplicant ? "Across 3 applications" : "-0.6 days faster"
                  }
                  accent="amber"
                />
              </div>
              <div className="dashboard-grid">
                <section className="panel panel--wide">
                  <div className="panel-title">
                    <div>
                      <span className="eyebrow">
                        {isApplicant ? "Your activity" : "Application volume"}
                      </span>
                      <h4>
                        {isApplicant
                          ? "Permit progress"
                          : "Applications this month"}
                      </h4>
                    </div>
                    <button className="quiet-button">Last 7 days v</button>
                  </div>
                  {isApplicant ? (
                    <div className="progress-card">
                      <div className="progress-top">
                        <b>BP-2024-0184</b>
                        <Status tone="amber">In assessment</Status>
                      </div>
                      <h5>Bayanihan Cafe</h5>
                      <div className="steps">
                        <span className="done">Submitted</span>
                        <span className="current">Assessment</span>
                        <span>Inspection</span>
                        <span>Released</span>
                      </div>
                      <div className="progress-line">
                        <i></i>
                      </div>
                      <p>
                        Assigned to Business Permit Assessor <b>Maria Santos</b>
                      </p>
                    </div>
                  ) : (
                    <>
                      <div className="chart-meta">
                        <strong>248</strong>
                        <span>
                          <b>+18.6%</b> vs last month
                        </span>
                      </div>
                      <Bars
                        values={
                          isAssessor
                            ? [40, 56, 48, 70, 63, 88, 76]
                            : isInspector
                              ? [30, 62, 44, 84, 58, 70, 90]
                              : [38, 58, 45, 71, 61, 83, 75]
                        }
                      />
                    </>
                  )}
                </section>
                <section className="panel">
                  <div className="panel-title">
                    <div>
                      <span className="eyebrow">Quick access</span>
                      <h4>Shortcuts</h4>
                    </div>
                  </div>
                  <div className="shortcuts">
                    <button>
                      <span>+</span> New application
                    </button>
                    <button>
                      <span>M</span> View map
                    </button>
                    <button>
                      <span>R</span> Generate report
                    </button>
                  </div>
                </section>
              </div>
              <section className="panel panel--table">
                <div className="panel-title">
                  <div>
                    <span className="eyebrow">
                      {isApplicant ? "Recent submissions" : "Live queue"}
                    </span>
                    <h4>
                      {isApplicant
                        ? "Your applications"
                        : isAssessor
                          ? "Assessment queue"
                          : isInspector
                            ? "Today's inspection route"
                            : "Recent applications"}
                    </h4>
                    </div>
                  <button className="link-button">
                    View all <span>-&gt;</span>
                  </button>
                </div>
                {isInspector ? <InspectorTable /> : <ApplicationTable assessor={isAssessor} applications={data?.applications} />}
              </section>
            </>
          )}
        </div>
      </main>
    </div>
  );
}

function GISPanel({ data }) {
  return (
    <>
    <div className="gis-layout">
      <section className="panel map-panel">
        <div className="map-toolbar">
          <span className="eyebrow">Isabela, Negros Occidental</span>
          <div>
            <button className="map-tool is-selected">All layers</button>
            <button className="map-tool">Infrastructure</button>
            <button className="map-tool">Businesses</button>
          </div>
        </div>
        <div className="map-canvas">
          <div className="map-label map-label--one">District 1</div>
          <div className="map-label map-label--two">Poblacion</div>
          <div className="map-road road-one"></div>
          <div className="map-road road-two"></div>
          <div className="map-road road-three"></div>
          <div className="river"></div>
          {[
            "31% 32%",
            "48% 22%",
            "58% 53%",
            "27% 69%",
            "75% 42%",
            "67% 76%",
            "43% 81%",
            "83% 67%",
          ].map((position, index) => (
            <i
              className={`map-pin pin-${index % 3}`}
              style={{
                left: position.split(" ")[0],
                top: position.split(" ")[1],
              }}
              key={position}
            ></i>
          ))}
        </div>
        <div className="map-legend">
          <span>
            <i className="legend-dot legend-dot--blue"></i> Business permits
          </span>
          <span>
            <i className="legend-dot legend-dot--teal"></i> Roads
          </span>
          <span>
            <i className="legend-dot legend-dot--amber"></i> Utilities
          </span>
        </div>
      </section>
      <aside className="map-side">
        <div className="panel">
          <span className="eyebrow">Map summary</span>
          <h4>Infrastructure pulse</h4>
          <div className="map-stat">
            <b>1,284</b>
            <span>mapped businesses</span>
          </div>
          <div className="map-stat">
            <b>86 km</b>
            <span>road network tracked</span>
          </div>
          <div className="map-stat">
            <b>24</b>
            <span>active infrastructure issues</span>
          </div>
        </div>
        <div className="panel">
          <div className="panel-title">
            <h4>Layer controls</h4>
            <span className="toggle is-on"></span>
          </div>
          <div className="layer">
            <span className="legend-dot legend-dot--blue"></span>Business
            locations <b>486</b>
          </div>
          <div className="layer">
            <span className="legend-dot legend-dot--teal"></span>Road network{" "}
            <b>86 km</b>
          </div>
          <div className="layer">
            <span className="legend-dot legend-dot--amber"></span>Utilities{" "}
            <b>92</b>
          </div>
        </div>
      </aside>
    </div>
    <section className="panel panel--table gis-table"><div className="panel-title"><div><span className="eyebrow">Registered layers</span><h4>Infrastructure register</h4></div><button className="link-button">Export <span>-&gt;</span></button></div><InfrastructureTable points={data?.infrastructure} /></section>
    </>
  );
}

function SuperPanel() {
  return (
    <>
      <div className="stats-grid">
        <Stat
          label="System users"
          value="126"
          note="+9 this quarter"
          accent="blue"
        />
        <Stat
          label="Active modules"
          value="08"
          note="All systems operational"
          accent="teal"
        />
        <Stat
          label="Audit events"
          value="1,842"
          note="Last 30 days"
          accent="amber"
        />
      </div>
      <div className="dashboard-grid">
        <section className="panel panel--wide">
          <div className="panel-title">
            <div>
              <span className="eyebrow">Platform health</span>
              <h4>Service availability</h4>
            </div>
            <Status>Operational</Status>
          </div>
          <div className="health-grid">
            <div>
              <strong>99.98%</strong>
              <span>Uptime this month</span>
            </div>
            <div>
              <strong>42 ms</strong>
              <span>Average response</span>
            </div>
            <div>
              <strong>0</strong>
              <span>Critical incidents</span>
            </div>
          </div>
          <Bars values={[70, 76, 82, 75, 91, 88, 94]} />
        </section>
        <section className="panel">
          <span className="eyebrow">Access control</span>
          <h4>Role distribution</h4>
          <div className="donut">
            <span>
              126<small>users</small>
            </span>
          </div>
          <div className="role-list">
            <span>
              <i className="dot-blue"></i> Administrators <b>12</b>
            </span>
            <span>
              <i className="dot-teal"></i> Field teams <b>38</b>
            </span>
            <span>
              <i className="dot-amber"></i> Applicants <b>76</b>
            </span>
          </div>
        </section>
      </div>
      <section className="panel panel--table"><div className="panel-title"><div><span className="eyebrow">Access directory</span><h4>System users</h4></div><button className="link-button">Manage users <span>-&gt;</span></button></div><UserTable /></section>
    </>
  );
}

function App() {
  const [currentUser] = useState(() => {
    try {
      return JSON.parse(localStorage.getItem("bizease_user") || "null");
    } catch {
      return null;
    }
  });
  const accessibleRoles = currentUser?.role === "super"
    ? roles
    : roles.filter((role) => role.id === (currentUser?.role || "applicant"));
  const [activeRole, setActiveRole] = useState(() => {
    try {
      return (
        JSON.parse(localStorage.getItem("bizease_user") || "{}").role || "applicant"
      );
    } catch {
      return "applicant";
    }
  });
  const [apiData, setApiData] = useState(null);

  useEffect(() => {
    if (!currentUser) {
      window.location.href = "/bizease/login.php";
    }
  }, [currentUser]);

  useEffect(() => {
    let mounted = true;
    Promise.all([getDashboard(activeRole), getApplications(activeRole)])
      .then(([dashboard, applications]) => {
        if (mounted)
          setApiData({ ...dashboard, applications: applications.data });
      })
      .catch(() => {
        if (mounted) setApiData(null);
      });
    return () => {
      mounted = false;
    };
  }, [activeRole]);

  useEffect(() => {
    const loginButton = document.querySelector(".login-card .login-button");
    if (!loginButton) return undefined;
    const openLogin = () => {
      window.location.href = "/bizease/login.html";
    };
    loginButton.addEventListener("click", openLogin);
    return () => loginButton.removeEventListener("click", openLogin);
  });

  return (
    <div className="presentation">
      <header className="presentation-header">
        <Brand />
        <div className="project-title">
          <span>BIZEASE ISABELA</span>
          <h1>Local business permitting, made visible.</h1>
          <p>
            BIZEASE_ISABELA <b>·</b> Local Business Permitting with Integrated
            Infrastructure Mapping System
          </p>
        </div>
        <div className="header-meta">
          <span>{currentUser?.full_name || "Guest"}</span>
          <button className="logout-button" onClick={() => { localStorage.removeItem("bizease_user"); window.location.href = "/bizease/login.php"; }}>Sign out</button>
        </div>
      </header>
      <div className="role-tabs">
        <span className="tabs-label">Authorized workspace</span>
        {accessibleRoles.map((role) => (
          <button
            className={activeRole === role.id ? "is-active" : ""}
            onClick={() => setActiveRole(role.id)}
            key={role.id}
          >
            <span>{role.short}</span>
            {role.label}
          </button>
        ))}
      </div>
      <section className="board">
        <div className="board-intro">
          <span className="eyebrow">01 / Product ecosystem</span>
          <h2>
            A clearer path from application
            <br />
            to approval.
          </h2>
          <p>
            One connected system for applicants, permit teams, inspectors, and
            the infrastructure decisions behind a thriving Isabela, Negros Occidental.
          </p>
          <div className="board-note">
            <span className="note-line"></span>
            <span>
              Designed for local government teams
              <br />
              and the communities they serve.
            </span>
          </div>
        </div>
        <div className="login-card">
          <div className="login-brand">
            <Brand />
            <span>SECURE PORTAL ACCESS</span>
          </div>
          <div className="login-copy">
            <span className="eyebrow">Welcome back</span>
            <h3>
              Sign in to
              <br />
              <b>move business forward.</b>
            </h3>
            <p>
              Access your permitting workspace and keep every step on track.
            </p>
          </div>
          <label>
            USERNAME
            <input value="juan.delacruz@sample.test" readOnly />
          </label>
          <label>
            PASSWORD
            <div className="password">
              <input value="••••••••••••" readOnly />
              <span>SHOW</span>
            </div>
          </label>
          <div className="login-options">
            <span>
              <i className="checkbox"></i> Remember me
            </span>
            <a href="#forgot">Forgot password?</a>
          </div>
          <button className="login-button">
            Sign in <span>-&gt;</span>
          </button>
          <small className="login-foot">
            For authorized users of the Municipality of Isabela, Negros Occidental
          </small>
        </div>
      </section>
      <section className="screens-section">
        <div className="section-heading">
          <div>
            <span className="eyebrow">02 / Role-based workspaces</span>
            <h2>One system. Every perspective.</h2>
          </div>
          <p>
            High-fidelity desktop views built around the real rhythm of
            Philippine local government permitting.
          </p>
        </div>
        <div className="featured-screen">
          <DashboardScreen role={activeRole} data={apiData} />
        </div>
        <div className="screen-caption">
          <span className="caption-number">
            0{roles.findIndex((role) => role.id === activeRole) + 2}
          </span>
          <div>
            <b>
              {roles.find((role) => role.id === activeRole)?.label} dashboard
            </b>
            <span>
              {roles.find((role) => role.id === activeRole)?.subtitle}
            </span>
          </div>
          <span className="caption-rule"></span>
          <span className="caption-tech">
            HTML / CSS / JAVASCRIPT
            <br />
            PHP / MYSQL / GIS
          </span>
        </div>
      </section>
      <footer className="presentation-footer">
        <Brand compact />
        <span>Product design system / Isabela, Negros Occidental</span>
        <span>© 2026 BIZEASE</span>
      </footer>
    </div>
  );
}

export default App;

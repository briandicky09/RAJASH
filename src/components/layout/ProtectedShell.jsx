import React, { useState, useEffect } from 'react';
import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth } from '../../context/AuthContext';
import AppSidebar from './AppSidebar';
import AppHeader from './AppHeader';

const ROUTE_TITLES = {
  '/dashboard': 'Dashboard Keuangan',
  '/pemasukan': 'Pencatatan Pemasukan',
  '/pengeluaran': 'Pencatatan Pengeluaran',
  '/piutang': 'Pengelolaan Piutang Pelanggan',
  '/rekapitulasi': 'Rekapitulasi Keuangan'
};

export default function ProtectedShell() {
  const { isAuthenticated } = useAuth();
  const location = useLocation();
  const [sidebarOpen, setSidebarOpen] = useState(false);

  // Close mobile drawer automatically on route transitions
  useEffect(() => {
    setSidebarOpen(false);
  }, [location.pathname]);

  // Allow Escape key to close the mobile sidebar and lock body scroll when open below lg
  useEffect(() => {
    if (!sidebarOpen) return undefined;

    const handleKeyDown = (e) => {
      if (e.key === 'Escape') {
        setSidebarOpen(false);
      }
    };
    window.addEventListener('keydown', handleKeyDown);

    const prevOverflow = document.body.style.overflow;
    if (window.innerWidth < 992) {
      document.body.style.overflow = 'hidden';
    }

    return () => {
      window.removeEventListener('keydown', handleKeyDown);
      document.body.style.overflow = prevOverflow;
    };
  }, [sidebarOpen]);

  if (!isAuthenticated) {
    return <Navigate to="/login" state={{ from: location }} replace />;
  }

  const pageTitle = ROUTE_TITLES[location.pathname] || 'Sistem Keuangan RAJASH';

  return (
    <div className="rj-app-wrapper">
      <AppSidebar isOpen={sidebarOpen} onClose={() => setSidebarOpen(false)} />

      <div className="rj-main-area">
        <AppHeader
          title={pageTitle}
          onOpenMobileMenu={() => setSidebarOpen(true)}
        />

        <Outlet />
      </div>
    </div>
  );
}



import React from 'react';
import { ShieldAlert } from 'lucide-react';
import { useAuth } from '../stores/AuthContext';
import { hasAnyPermission } from '../utils/permissions';

interface PermissionGuardProps {
  requiredPermissions: string[];
  children: React.ReactNode;
  fallback?: React.ReactNode;
}

export const PermissionGuard: React.FC<PermissionGuardProps> = ({
  requiredPermissions,
  children,
  fallback,
}) => {
  const { user } = useAuth();
  const allowed =
    requiredPermissions.length === 0 || hasAnyPermission(user, requiredPermissions);

  if (!allowed) {
    return (
      fallback ?? (
        <div className="rounded-xl border border-amber-500/30 bg-amber-950/20 p-6 text-center">
          <ShieldAlert className="mx-auto mb-2 h-7 w-7 text-amber-400" />
          <h3 className="text-sm font-semibold text-amber-200">Akses Terbatas Oleh Permission Backend</h3>
          <p className="mt-1 text-xs text-slate-400">
            Peran Anda ({user?.role ?? 'Unknown'}) tidak memiliki izin ({requiredPermissions.join(', ')}) untuk modul ini.
          </p>
        </div>
      )
    );
  }

  return <>{children}</>;
};

import { Navigate } from 'react-router-dom';
import GestionAuth from '../services/Auth';

function AdminGuard({ children, allowedRoles = ['admin'] }) {
  const user = GestionAuth.getUser();

  if (!GestionAuth.isAuthenticated()) {
    return <Navigate to="/login" replace />;
  }

  if (!user || !allowedRoles.includes(user.role)) {
    const destination = user?.role === 'admin'
      ? '/admin'
      : user?.role === 'gerant'
        ? '/gerant'
        : '/';
    return <Navigate to={destination} replace />;
  }

  return children;
}

export default AdminGuard;
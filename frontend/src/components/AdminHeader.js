import { useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import GestionAuth from '../services/Auth';

function Header() {
  const navigate = useNavigate();
  const location = useLocation();
  const [user, setUser] = useState(GestionAuth.getUser());

  useEffect(() => {
    setUser(GestionAuth.getUser());
  }, [location.pathname]);

  async function handleLogout() {
    try {
      await GestionAuth.logout();
    } catch {
      console.error('La déconnexion côté serveur a échoué.');
    }

    setUser(null);
    navigate('/', { replace: true });
  }

  return (
    <>
      <header style={{ padding: '15px 20px', backgroundColor: '#f8f9fa', borderBottom: '1px solid #ddd', display: 'flex', justifyContent: 'space-between' }}>
        <div style={{ fontWeight: 'bold', fontSize: '1.2rem' }}>
          <Link to="/" style={{ textDecoration: 'none', color: '#333' }}>Réservation Hôtel</Link>
        </div>
        <nav style={{ display: 'flex', gap: '20px', alignItems: 'center' }}>
          {user?.role === 'admin' && (
            <>
              <Link to="/admin/users" style={{ textDecoration: 'none', color: '#007bff' }}>Utilisateurs</Link>
              <Link to="/admin/analysis" style={{ textDecoration: 'none', color: '#007bff' }}>Analyses</Link>
            </>
          )}
          {user?.role === 'gerant' && (
            <>
              <Link to="/gerant" style={{ textDecoration: 'none', color: '#007bff' }}>Hôtels</Link>
              <Link to="/gerant/reservations" style={{ textDecoration: 'none', color: '#007bff' }}>Réservations</Link>
            </>
          )}
          {GestionAuth.isAuthenticated() ? (
            <button type="button" onClick={handleLogout}>Déconnexion</button>
          ) : (
            <Link to="/login" className="button-link">Connexion</Link>
          )}

          <span style={{ margin: '0 10px', color: '#666' }}>|</span>
          <span style={{ color: '#666' }}>
            {user?.role === 'admin' ? 'Espace administrateur' : 'Espace gérant'}
          </span>
        </nav>
      </header>
    </>
  )
}

export default Header

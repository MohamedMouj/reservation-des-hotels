import React, { useCallback, useEffect, useState } from 'react';
import GestionUser from '../../services/GestionUtilisateurs';
import GestionAuth from '../../services/Auth';
import messageErreur from '../../services/messageErreur';
import Modal from '../../components/Modal';
import ConfirmationModal from '../../components/ConfirmationModal';

function Users() {
  const [pagination, setPagination] = useState(null);
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');
  const [userEditee, setUserEditee] = useState(null);
  const [userASupprimer, setUserASupprimer] = useState(null);
  const [confirmationModification, setConfirmationModification] = useState(false);
  const [formData, setFormData] = useState({ name: '', email: '', telephone: '', role: 'client' });
  const utilisateurConnecte = GestionAuth.getUser();

  const chargerUtilisateurs = useCallback(async (pageDemandee = 1) => {
    try {
      setLoading(true);
      setPagination(await GestionUser.getUtilisateurs(pageDemandee));
      setPage(pageDemandee);
    } catch (requestError) {
      setError(messageErreur(requestError, 'Impossible de charger les utilisateurs.'));
    } finally {
      setLoading(false);
    }
  }, []);

  function commencerModification(user) {
    setUserEditee(user);
    setFormData({
      name: user.name,
      email: user.email,
      telephone: user.telephone || '',
      role: user.role,
    });
    setError('');
    setMessage('');
  }

  function annulerModification() {
    setUserEditee(null);
    setFormData({ name: '', email: '', telephone: '', role: 'client' });
    setConfirmationModification(false);
  }

  function modifierChamp(event) {
    const { name, value } = event.target;
    setFormData((current) => ({ ...current, [name]: value }));
  }

  function demanderConfirmationModification(event) {
    event.preventDefault();
    setError('');
    setConfirmationModification(true);
  }

  async function enregistrerModification() {
    try {
      setSaving(true);
      setError('');
      const result = await GestionUser.modifierUser(userEditee.id, formData);
      setMessage(result.message);
      annulerModification();
      await chargerUtilisateurs(page);
    } catch (requestError) {
      setMessage('');
      setError(messageErreur(requestError, "L'utilisateur n’a pas pu être modifié."));
    } finally {
      setSaving(false);
    }
  }

  function demanderSuppression(user) {
    setUserASupprimer(user);
  }

  async function supprimer() {
    if (!userASupprimer) return;
    try {
      setError('');
      const result = await GestionUser.supprimeUser(userASupprimer.id);
      setMessage(result.message);
      await chargerUtilisateurs(page);
    } catch (requestError) {
      setMessage('');
      setError(messageErreur(requestError, "L'utilisateur n’a pas pu être supprimé."));
    }
    setUserASupprimer(null);
  }

  useEffect(() => {
    chargerUtilisateurs(1);
  }, [chargerUtilisateurs]);

  return (
    <main className="page-container">
      <p className="eyebrow">Administration</p>
      <h1>Utilisateurs</h1>
      <p>Gérez les comptes clients, gérants et administrateurs de la plateforme.</p>
      {error && <p className="feedback feedback-error" role="alert">{error}</p>}
      {message && <p className="feedback feedback-success" role="status">{message}</p>}
      {userEditee && (
        <Modal
          title={`Modifier ${userEditee.name}`}
          onClose={annulerModification}
          closeDisabled={saving}
        >
          {error && <p className="feedback feedback-error" role="alert">{error}</p>}
          <form className="booking-panel" onSubmit={demanderConfirmationModification}>
            <div className="form-grid">
              <label>
                Nom
                <input name="name" value={formData.name} onChange={modifierChamp} required maxLength={255} />
              </label>
              <label>
                Adresse e-mail
                <input name="email" type="email" value={formData.email} onChange={modifierChamp} required maxLength={255} />
              </label>
              <label>
                Téléphone
                <input name="telephone" type="tel" value={formData.telephone} onChange={modifierChamp} maxLength={32} />
              </label>
              <label>
                Rôle
                <select
                  name="role"
                  value={formData.role}
                  onChange={modifierChamp}
                  disabled={utilisateurConnecte?.id === userEditee.id}
                >
                  <option value="client">Client</option>
                  <option value="gerant">Gérant</option>
                  <option value="admin">Administrateur</option>
                </select>
                {utilisateurConnecte?.id === userEditee.id && (
                  <small>Vous ne pouvez pas modifier votre propre rôle.</small>
                )}
              </label>
            </div>
            <div className="button-row">
              <button type="submit" disabled={saving}>{saving ? 'Enregistrement…' : 'Enregistrer'}</button>
              <button type="button" className="button-secondary" disabled={saving} onClick={annulerModification}>
                Annuler
              </button>
            </div>
          </form>
          <ConfirmationModal
            open={confirmationModification}
            title="Confirmer la modification"
            message={`Enregistrer les modifications du compte de ${userEditee.name} ?`}
            confirmLabel="Enregistrer"
            onConfirm={enregistrerModification}
            onClose={() => setConfirmationModification(false)}
          />
        </Modal>
      )}
      {loading ? (
        <p className="feedback">Chargement…</p>
      ) : (
        <>
          {!pagination?.data?.length ? (
            <p className="feedback">Aucun utilisateur trouvé.</p>
          ) : (
            <div className="table-scroll">
              <table className="data-table">
                <thead>
                  <tr><th>Nom</th><th>Adresse e-mail</th><th>Téléphone</th><th>Rôle</th><th>Inscription</th><th>Action</th></tr>
                </thead>
                <tbody>
                  {pagination.data.map((user) => (
                    <tr key={user.id}>
                      <td>{user.name}</td>
                      <td>{user.email}</td>
                      <td>{user.telephone || '—'}</td>
                      <td>{user.role === 'gerant' ? 'Gérant' : user.role === 'admin' ? 'Administrateur' : 'Client'}</td>
                      <td>{new Date(user.created_at).toLocaleDateString('fr-FR')}</td>
                      <td>
                        <div className="action-cell">
                          <button type="button" disabled={loading || saving} onClick={() => commencerModification(user)}>
                            Modifier
                          </button>
                          {user.role !== 'admin' && (
                            <button type="button" disabled={loading || saving} onClick={() => demanderSuppression(user)}>
                              Supprimer
                            </button>
                          )}
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
          {pagination?.last_page > 1 && (
            <div className="pagination">
              <button type="button" disabled={page <= 1} onClick={() => chargerUtilisateurs(page - 1)}>Précédent</button>
              <span>Page {page} sur {pagination.last_page}</span>
              <button type="button" disabled={page >= pagination.last_page} onClick={() => chargerUtilisateurs(page + 1)}>Suivant</button>
            </div>
          )}
        </>
      )}
      <ConfirmationModal
        open={Boolean(userASupprimer)}
        title="Supprimer l’utilisateur ?"
        message={`Voulez-vous vraiment supprimer le compte de ${userASupprimer?.name || 'cet utilisateur'} ? Cette action est définitive.`}
        confirmLabel="Supprimer"
        danger
        onConfirm={supprimer}
        onClose={() => setUserASupprimer(null)}
      />
    </main>
  );
}

export default Users;

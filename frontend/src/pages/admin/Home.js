import React, { useCallback, useEffect, useState } from 'react';
import GestionHotelsService from '../../services/GestionHotels';
import ListeHotels from '../../components/admin/hotels/ListeHotels';
import FormulaireHotel from '../../components/admin/hotels/FormulaireHotel';
import Statistiques from '../../components/admin/hotels/Statistique';
import Modal from '../../components/Modal';
import ConfirmationModal from '../../components/ConfirmationModal';
import messageErreur from '../../services/messageErreur';


function AdminHome() {
  const service = GestionHotelsService;
  const [hotels, setHotels] = useState([]);
  const [hotelEdit, setHotelEdit] = useState(null);
  const [hotelASupprimer, setHotelASupprimer] = useState(null);
  const [showForm, setShowForm] = useState(false);
  const [recherche, setRecherche] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [message, setMessage] = useState('');

  const chargerHotels = useCallback(async () => {
    try {
      setLoading(true);
      setError('');
      const data = await service.getToutesHotels(true);
      setHotels(data);
    } catch (error) {
      setError(messageErreur(error, 'Erreur lors du chargement des hôtels.'));
    } finally {
      setLoading(false);
    }
  }, [service]);

  useEffect(() => {
    chargerHotels();
  }, [chargerHotels]);

  const ajouterHotel = async (hotelData) => {
    try {
      const hotelCree = await service.ajouterHotel(hotelData);
      await chargerHotels();
      setHotelEdit(hotelCree);
      setMessage('Hôtel ajouté. Vous pouvez maintenant ajouter ses photos.');
      return hotelCree;
    } catch (error) {
      setError(messageErreur(error, 'L’hôtel n’a pas pu être ajouté.'));
      throw error;
    }
  };

  const modifierHotel = async (id, donneesModifiees) => {
    try {
      await service.modifierHotel(id, donneesModifiees);
      await chargerHotels();
      setMessage('Hôtel modifié.');
      setHotelEdit(null);
      setShowForm(false);
      return true;
    } catch (error) {
      setError(messageErreur(error, 'L’hôtel n’a pas pu être modifié.'));
      throw error;
    }
  };

  const demanderSuppressionHotel = (id) => {
    setHotelASupprimer(hotels.find((hotel) => hotel.id === id) || { id });
  };

  const supprimerHotel = async () => {
    if (!hotelASupprimer) return;

    try {
      await service.supprimerHotel(hotelASupprimer.id);
      await chargerHotels();
      setMessage('Hôtel supprimé.');
    } catch (error) {
      setError(messageErreur(error, 'L’hôtel n’a pas pu être supprimé.'));
    }
    setHotelASupprimer(null);
  };

  const editerHotel = (hotel) => {
    setHotelEdit(hotel);
    setShowForm(true);
  };

  const annulerEdition = () => {
    setHotelEdit(null);
    setShowForm(false);
  };

  const hotelsFiltres = service.rechercherHotels(hotels, recherche);
  const stats = service.getStatistiques(hotels);

  return (
    <div className="app" >
      <header className="app-header" style={{ padding: '30px', textAlign: 'center', color: '#fff' }}>
        <h1>Gestion des Hôtels</h1>
        <p>Plateforme de réservation et catalogue d'hôtels</p>
      </header>

      <div className="app-container" style={{ maxWidth: '1000px', margin: '0 auto', padding: '0 20px' }}>
        <Statistiques stats={stats} />
        {error && <p className="feedback feedback-error" role="alert">{error}</p>}
        {message && <p className="feedback feedback-success" role="status">{message}</p>}

        <div style={{ display: 'flex', gap: '15px', marginBottom: '20px' }}>
          <input
            type="text"
            placeholder="Rechercher par nom, ville ou description..."
            value={recherche}
            onChange={(e) => setRecherche(e.target.value)}
            style={{ flex: 1, padding: '12px 15px', borderRadius: '8px', border: 'none', fontSize: '1rem' }}
          />
          {!showForm && (
            <button onClick={() => setShowForm(true)} style={{ padding: '12px 20px', background: '#4CAF50', color: '#fff', border: 'none', borderRadius: '8px', cursor: 'pointer', fontWeight: 'bold' }}>
              + Ajouter un Hôtel
            </button>
          )}
        </div>

        {showForm && (
          <Modal
            title={hotelEdit ? 'Modifier l’hôtel' : 'Ajouter un hôtel'}
            onClose={annulerEdition}
            size="large"
          >
            <FormulaireHotel
              hotel={hotelEdit}
              onAjouter={ajouterHotel}
              onModifier={modifierHotel}
              onAnnuler={annulerEdition}
            />
          </Modal>
        )}

        {loading ? (
          <div style={{ color: '#fff', textAlign: 'center', padding: '40px' }}>Chargement...</div>
        ) : (
          <ListeHotels hotels={hotelsFiltres} onEditer={editerHotel} onSupprimer={demanderSuppressionHotel} />
        )}
      </div>
      <ConfirmationModal
        open={Boolean(hotelASupprimer)}
        title="Supprimer l’hôtel ?"
        message={`Voulez-vous vraiment supprimer ${hotelASupprimer?.nom || 'cet hôtel'} ? Cette action est définitive.`}
        confirmLabel="Supprimer"
        danger
        onConfirm={supprimerHotel}
        onClose={() => setHotelASupprimer(null)}
      />
    </div>
  );
}

export default AdminHome;
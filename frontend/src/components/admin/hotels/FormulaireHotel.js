import React, { useState, useEffect } from 'react';
import GestionHotelsService from '../../../services/GestionHotels';
import messageErreur from '../../../services/messageErreur';
import PhotoGalleryManager from '../PhotoGalleryManager';
import ConfirmationModal from '../../ConfirmationModal';

const hotelInitial = {
  nom: '',
  address: '',
  description: '',
  ville_id: '',
  distance_monument_km: '',
};

const FormulaireHotel = ({ hotel, onAjouter, onModifier, onAnnuler }) => {
  const [formData, setFormData] = useState(hotelInitial);
  const [villes, setVilles] = useState([]);
  const [erreur, setErreur] = useState('');
  const [chargementVilles, setChargementVilles] = useState(true);
  const [confirmationOuverte, setConfirmationOuverte] = useState(false);
  const [enregistrement, setEnregistrement] = useState(false);

  useEffect(() => {
    if (hotel) {
      setFormData({
        nom: hotel.nom,
        address: hotel.address,
        description: hotel.description,
        ville_id: hotel.ville_id || '',
        distance_monument_km: hotel.distance_monument_km ?? '',
      });
    } else {
      setFormData(hotelInitial);
    }
  }, [hotel]);

  useEffect(() => {
    let actif = true;

    GestionHotelsService.getVilles()
      .then((catalogue) => {
        if (actif) setVilles(catalogue);
      })
      .catch((requestError) => {
        if (actif) setErreur(messageErreur(requestError, 'Impossible de charger les villes.'));
      })
      .finally(() => {
        if (actif) setChargementVilles(false);
      });

    return () => {
      actif = false;
    };
  }, []);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setFormData(prev => ({ ...prev, [name]: value }));
  };

  const handleSubmit = (e) => {
    e.preventDefault();
    setErreur('');
    setConfirmationOuverte(true);
  };

  const confirmerEnregistrement = async () => {
    const donnees = {
      ...formData,
      ville_id: Number(formData.ville_id),
      distance_monument_km: formData.distance_monument_km === ''
        ? null
        : Number(formData.distance_monument_km),
    };
    try {
      setEnregistrement(true);
      if (hotel) {
        await onModifier(hotel.id, donnees);
      } else {
        await onAjouter(donnees);
      }
      setConfirmationOuverte(false);
    } catch (requestError) {
      setErreur(messageErreur(requestError, 'L’hôtel n’a pas pu être enregistré.'));
      setConfirmationOuverte(false);
    } finally {
      setEnregistrement(false);
    }
  };

  return (
    <>
      <form onSubmit={handleSubmit} style={{ display: 'flex', flexDirection: 'column', gap: '15px' }}>
        <div>
          <label style={{ display: 'block', fontWeight: 'bold' }}>Nom de l'hôtel:</label>
          <input type="text" name="nom" value={formData.nom} onChange={handleChange} required style={{ width: '100%', padding: '10px', borderRadius: '6px', border: '1px solid #ccc' }} />
        </div>
        <div>
          <label style={{ display: 'block', fontWeight: 'bold' }}>Ville:</label>
          <select name="ville_id" value={formData.ville_id} onChange={handleChange} required disabled={chargementVilles} style={{ width: '100%', padding: '10px', borderRadius: '6px', border: '1px solid #ccc' }}>
            <option value="">{chargementVilles ? 'Chargement des villes…' : 'Choisir une ville'}</option>
            {villes.map((ville) => <option key={ville.id} value={ville.id}>{ville.nom}</option>)}
          </select>
        </div>
        <div>
          <label style={{ display: 'block', fontWeight: 'bold' }}>Distance au monument célèbre (km):</label>
          <input type="number" name="distance_monument_km" value={formData.distance_monument_km} onChange={handleChange} min="0" max="999999.99" step="0.01" style={{ width: '100%', padding: '10px', borderRadius: '6px', border: '1px solid #ccc' }} />
          <small>Laissez vide si cette distance n’a pas été mesurée.</small>
        </div>
        <div>
          <label style={{ display: 'block', fontWeight: 'bold' }}>Adresse:</label>
          <input type="text" name="address" value={formData.address} onChange={handleChange} required style={{ width: '100%', padding: '10px', borderRadius: '6px', border: '1px solid #ccc' }} />
        </div>
        <div>
          <label style={{ display: 'block', fontWeight: 'bold' }}>Description:</label>
          <textarea name="description" value={formData.description} onChange={handleChange} required style={{ width: '100%', padding: '10px', borderRadius: '6px', border: '1px solid #ccc', minHeight: '80px' }} />
        </div>
        {hotel && (
          <PhotoGalleryManager
            hotelId={hotel.id}
            initialPhotos={hotel.photos || []}
          />
        )}
        {!hotel && <p>Enregistrez l’hôtel pour pouvoir ajouter ses photos.</p>}
        <div style={{ display: 'flex', gap: '10px' }}>
          {erreur && <p className="feedback feedback-error" role="alert">{erreur}</p>}
          {!chargementVilles && villes.length === 0 && !erreur && (
            <p className="feedback feedback-error" role="alert">Aucune ville disponible dans le catalogue.</p>
          )}
          <button type="submit" disabled={chargementVilles || villes.length === 0 || enregistrement} style={{ padding: '10px 20px', background: '#4CAF50', color: '#fff', border: 'none', borderRadius: '6px', cursor: 'pointer' }}>
            {hotel ? 'Modifier' : 'Ajouter'}
          </button>
          <button type="button" disabled={enregistrement} onClick={onAnnuler} style={{ padding: '10px 20px', background: '#757575', color: '#fff', border: 'none', borderRadius: '6px', cursor: 'pointer' }}>
            Annuler
          </button>
        </div>
      </form>
      <ConfirmationModal
        open={confirmationOuverte}
        title={hotel ? 'Confirmer la modification' : 'Confirmer l’ajout'}
        message={hotel
          ? 'Enregistrer les modifications apportées à cet hôtel ?'
          : 'Ajouter cet hôtel au catalogue ?'}
        confirmLabel={hotel ? 'Enregistrer' : 'Ajouter'}
        onConfirm={confirmerEnregistrement}
        onClose={() => setConfirmationOuverte(false)}
      />
    </>
  );
};

export default FormulaireHotel;
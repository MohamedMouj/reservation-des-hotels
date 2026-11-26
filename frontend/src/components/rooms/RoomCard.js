import React from 'react';
import GestionHotelsService from '../../services/GestionHotels';

export default function RoomCard({ chambre }) {
  const roomCover = chambre.photos?.find((photo) => photo.is_cover) || chambre.photos?.[0];

  return (
    <div style={{ border: '1px solid #007BFF', padding: '10px', borderRadius: '5px', width: '200px' }}>
      <img
        className="admin-room-cover"
        src={roomCover
          ? GestionHotelsService.getPhotoUrl(roomCover.path)
          : `${process.env.PUBLIC_URL || ''}/images/hotel-room.jpg`}
        alt={`Chambre ${chambre.numero}`}
      />
      <h4>Chambre N°{chambre.numero}</h4>
      <p><strong>Type:</strong> {chambre.type}</p>
      <p><strong>Capacité:</strong> {chambre.capacite} pers.</p>
      <p><strong>Tarif:</strong> {chambre.tarif_nuit} MAD / nuit</p>
      <p style={{ color: chambre.estDisponible ? 'green' : 'red', fontWeight: 'bold' }}>
        {chambre.estDisponible ? 'Ouverte aux réservations' : 'Fermée (maintenance)'}
      </p>
    </div>
  );
}
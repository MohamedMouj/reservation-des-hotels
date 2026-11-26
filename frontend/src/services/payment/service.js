import api from '../api';

class PaymentService {
  async processPayment(paymentId) {
    const response = await api.post(`/payments/${paymentId}/process`);
    return response.data;
  }

  async refund(paymentId) {
    const response = await api.post(`/payments/${paymentId}/refund`);
    return response.data;
  }
}

const paymentService = new PaymentService();

export default paymentService;

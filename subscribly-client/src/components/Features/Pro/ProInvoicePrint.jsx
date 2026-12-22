import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { useParams } from 'react-router-dom';
import messageHandler from '../../../util/messageHandler';
import axiosAuth from '../../../api/axiosAuth';
const ProInvoicePrint = () => {
  const { invoiceNo } = useParams();
  const [invoice, setInvoice] = useState([]);
  const [customer, setCustomer] = useState({ name: '', mobile: '' });
  const [loading, setLoading] = useState(true);
  const [taxPercentage, setTaxPercentage] = useState(0);

  useEffect(() => {
    const fetchInvoice = async () => {
      if (!invoiceNo) {
        console.error('No invoice ID provided');
        return;
      }

      try {
         const  response = await axiosAuth.get(`/pro-invoice/${invoiceNo}`);
         const companyResponse = await axiosAuth.get('/company-details');
         // console.log(response);
          // Set customer and invoice data
        setCustomer(response.data.customer || { name: '', mobile: '' });
        setInvoice(response.data.invoice || []);
        setTaxPercentage(Number(companyResponse.data.details?.taxPercentage || 0));
      } catch (err) {
        messageHandler(
          err.response?.data?.message || 'Failed to load invoice.',
          'error'
        );
      } finally {
        setLoading(false);
      }
    };

    fetchInvoice();
  }, [invoiceNo]);

  if (loading) {
    return <p>Loading invoice...</p>;
  }

  if (!invoice.length) {
    return <p>No invoice data available.</p>;
  }
    const calculateSubtotal = (item) => item.quantity * item.price;

    //const subtotal = invoice.reduce((sum, item) => sum + calculateSubtotal(item), 0);
    let allsubtotal = 0;
    invoice.forEach((item) => {
        allsubtotal += Number(item.subtotal); // make sure subtotal is a number
    });

    const totaltax = invoice.reduce((sum, item) => sum + Number(item.tax_total || 0), 0);
    const Finaltotal = allsubtotal + totaltax;
  
    return (
    <div className="invoice">


            <h1 className="invoice__header">Invoice </h1>
            
            <div className="invoice__customer-info">
                <p><strong>Customer Name:</strong> {customer.name}</p>
                <p><strong>Mobile Number:</strong> {customer.mobile}</p>
                <p><strong>Invoice Number:</strong>  {invoiceNo}</p>
            </div>

            <table className="invoice__table">
                <thead>
                    <tr>
                        <th className="invoice__table-header">Product</th>
                        <th className="invoice__table-header">Type / Attributes</th>
                        <th className="invoice__table-header">Quantity</th>
                        <th className="invoice__table-header">Price</th>
                        <th className="invoice__table-header">Subtotal</th>
                        <th className="invoice__table-header">Tax</th>
                         <th className="invoice__table-header">Total</th>

                    </tr>
                </thead>
                <tbody>
                    {invoice.map((item, index) => (
                        <tr key={index}>
                            <td className="invoice__table-cell">{item.product_name}</td>
                             <td className="invoice__table-cell"> {item.variant_attributes?.length > 0 ? (
                                                    <div className="d-flex flex-column gap-1">
                                                        {item.variant_attributes.map(attr => (
                                                            <div key={attr.id}>
                                                                <span className="text-muted">
                                                                    {attr.name}:
                                                                </span>{" "}
                                                                <strong>{attr.value}</strong>
                                                            </div>
                                                        ))}
                                                    </div>
                                                ) : (
                                                    "-"
                                                )}
                            </td>
                            <td className="invoice__table-cell">{item.sell_quantity}{item.unit || '-'}</td>
                            <td className="invoice__table-cell">${Number(item.price).toFixed(2)}</td>
                            <td className="invoice__table-cell">${Number(item.subtotal).toFixed(2)}</td>
                            <td className="invoice__table-cell">${Number(item.tax_total).toFixed(2)}</td>
                            <td className="invoice__table-cell">${Number(item.total).toFixed(2)}</td>
                        </tr>
                    ))}
                   
                    <tr>
                        <td colSpan="6" className="invoice__table-cell"><strong>Subtotal</strong></td>
                        <td className="invoice__table-cell">${Number(allsubtotal).toFixed(2)}</td>
                    </tr>
                    <tr>
                        <td colSpan="6" className="invoice__table-cell"><strong>Tax</strong></td>
                        <td className="invoice__table-cell">${Number(totaltax).toFixed(2)}</td>
                    </tr>
                    <tr>
                        <td colSpan="6" className="invoice__table-cell"><strong>Total</strong></td>
                        <td className="invoice__table-cell">${Number(Finaltotal).toFixed(2)}</td>
                    </tr>
                </tbody>

            </table>

            <div className="invoice__totals">
                <p><strong>Subtotal:</strong> ${allsubtotal.toFixed(2)}</p>
                <p><strong>Tax ({taxPercentage}%):</strong> ${totaltax.toFixed(2)}</p>
                <p><strong>Total:</strong> ${Number(Finaltotal).toFixed(2)}</p>
            </div>
            <button onClick={() => window.print()} className="invoice__print-button">Print Invoice</button>
        </div>


    );
};

export default ProInvoicePrint;

using GeoProfs.Desktop.Services;
using Microsoft.Win32;
using System;
using System.Collections.Generic;
using System.IO;
using System.Linq;
using System.Net.Http;
using System.Text;
using System.Threading.Tasks;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Data;
using System.Windows.Documents;
using System.Windows.Input;
using System.Windows.Media;
using System.Windows.Media.Imaging;
using System.Windows.Navigation;
using System.Windows.Shapes;

namespace GeoProfs.Desktop.Views
{
    /// <summary>
    /// Interaction logic for ExportDialog.xaml
    /// </summary>
    public partial class ExportDialog : Window
    {
        private readonly IGeoProfsApiClient _apiClient;

        public ExportDialog(IGeoProfsApiClient apiClient)
        {
            _apiClient = apiClient;
            InitializeComponent();
        }

        private async void Export_Click(object sender, RoutedEventArgs e)
        {
            var format = (FormatComboBox.SelectedItem as ComboBoxItem)?.Content?.ToString();
            var period = (PeriodComboBox.SelectedItem as ComboBoxItem)?.Content?.ToString();
            if (format is null || period is null)
            {
                ShowError("Select a file format and time period.");
                return;
            }

            ExportButton.IsEnabled = false;
            IsEnabled = false;
            ErrorTextBlock.Visibility = Visibility.Collapsed;

            try
            {
                var export = await _apiClient.ExportManagerDataAsync(format, period);
                IsEnabled = true;
                var saveDialog = new SaveFileDialog
                {
                    AddExtension = true,
                    DefaultExt = format,
                    FileName = export.FileName ?? $"absence-data-{period}.{format}",
                    Filter = $"{format.ToUpperInvariant()} files (*.{format})|*.{format}|All files (*.*)|*.*",
                    Title = "Save absence data"
                };

                if (saveDialog.ShowDialog(this) != true)
                    return;

                await File.WriteAllBytesAsync(saveDialog.FileName, export.Content);
                DialogResult = true;
            }
            catch (ApiException ex)
            {
                ShowError(ex.Message);
            }
            catch (HttpRequestException ex)
            {
                ShowError($"Could not reach the export API: {ex.Message}");
            }
            catch (OperationCanceledException ex)
            {
                ShowError($"The export request was interrupted: {ex.Message}");
            }
            catch (IOException ex)
            {
                ShowError($"Could not save the export file: {ex.Message}");
            }
            catch (UnauthorizedAccessException ex)
            {
                ShowError($"You do not have permission to save the export file: {ex.Message}");
            }
            finally
            {
                IsEnabled = true;
                ExportButton.IsEnabled = true;
            }
        }

        private void ShowError(string message)
        {
            ErrorTextBlock.Text = message;
            ErrorTextBlock.Visibility = Visibility.Visible;
        }

        private void Cancel_Click(object sender, RoutedEventArgs e)
        {
            DialogResult = false;
        }
    }
}

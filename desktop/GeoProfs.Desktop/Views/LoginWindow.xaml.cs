using System;
using System.Collections.Generic;
using System.Linq;
using System.Text;
using System.Threading.Tasks;
using System.Windows;
using System.Windows.Controls;
using System.Windows.Data;
using System.Windows.Documents;
using System.Windows.Input;
using System.Windows.Media;
using System.Windows.Media.Imaging;
using System.Windows.Shapes;


namespace GeoProfs.Desktop.Views
{
    /// <summary>
    /// Interaction logic for LoginWindow.xaml
    /// </summary>
    public partial class LoginWindow : Window
    {
        private bool _loginInProgress;

        public LoginWindow()
        {
            InitializeComponent();
            Closing += LoginWindow_Closing;
        }

        private void LoginWindow_Closing(object sender, System.ComponentModel.CancelEventArgs e)
        {
            if (_loginInProgress)
            {
                e.Cancel = true;
            }
        }

        private async void LoginButton_Click(object sender, RoutedEventArgs e)
        {
            if (_loginInProgress || DataContext is not ViewModels.LoginViewModel viewModel)
            {
                return;
            }

            _loginInProgress = true;
            LoginButton.IsEnabled = false;

            try
            {
                viewModel.Password = PasswordInput.Password;

                var success = await viewModel.LoginAsync();

                if (success)
                {
                    _loginInProgress = false;
                    DialogResult = true;
                }
            }
            finally
            {
                _loginInProgress = false;
                LoginButton.IsEnabled = true;
            }
        }
    }
}
